<?php

namespace App\Jobs;

use App\Models\CatalogSyncRun;
use App\Models\Provider;
use App\Models\ProviderCredential;
use App\Services\GamingDbxApiClient;
use App\Services\GamingDbxCatalogProjector;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class SyncGamingDbxCatalogJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    public bool $failOnTimeout = true;

    public function __construct(private readonly int $runId) {}

    public function handle(GamingDbxApiClient $client, GamingDbxCatalogProjector $projector): void
    {
        $run = CatalogSyncRun::query()->find($this->runId);

        if (! $run) {
            return;
        }

        if ($run->status === CatalogSyncRun::STATUS_CANCELLING) {
            $run->update([
                'status' => CatalogSyncRun::STATUS_CANCELLED,
                'cancelled_at' => $run->cancelled_at ?? now(),
                'finished_at' => now(),
                'heartbeat_at' => now(),
            ]);

            return;
        }

        if (! in_array($run->status, [CatalogSyncRun::STATUS_QUEUED, CatalogSyncRun::STATUS_RUNNING], true)) {
            return;
        }

        $run->update([
            'status' => CatalogSyncRun::STATUS_RUNNING,
            'started_at' => $run->started_at ?? now(),
            'finished_at' => null,
            'cancelled_at' => null,
            'last_error' => null,
            'heartbeat_at' => now(),
        ]);

        $meta = $this->emptyMeta();

        try {
            $provider = Provider::query()->find($run->provider_id);

            if (! $provider || $provider->slug !== 'gamingdbx' || ! $provider->is_active) {
                throw new RuntimeException('The active GamingDBX catalog provider is not available.');
            }

            $providerConfig = is_array($provider->config['gamingdbx'] ?? null)
                ? $provider->config['gamingdbx']
                : [];
            $credential = ProviderCredential::query()
                ->where('provider_id', $provider->id)
                ->where('name', 'api_key')
                ->first();
            $apiKey = trim((string) ($credential?->value ?? ''));

            if ($apiKey === '') {
                throw new RuntimeException('GamingDBX API key is not configured.');
            }

            $perPage = max(1, min(250, (int) $run->per_page));
            $cursor = $run->mode === CatalogSyncRun::MODE_FULL
                ? $this->runFullSnapshot($run, $client, $projector, $providerConfig, $apiKey, $perPage, $meta)
                : $this->latestCommittedCursor($run);

            if ($cursor === null || $cursor === '') {
                throw new RuntimeException('GamingDBX incremental sync requires a completed full sync.');
            }

            $cursor = $this->applyChanges($run, $client, $projector, $providerConfig, $apiKey, $cursor, $perPage, $meta);
            $this->assertNotCancelled($run);

            $run->update([
                'status' => CatalogSyncRun::STATUS_COMPLETED,
                'processed_items' => $this->processedItems($meta),
                'total_items' => max((int) $run->total_items, $this->processedItems($meta)),
                'committed_cursor' => $cursor,
                'meta' => $meta,
                'finished_at' => now(),
                'heartbeat_at' => now(),
            ]);
        } catch (Throwable $exception) {
            $run = CatalogSyncRun::query()->find($this->runId);

            if (! $run || $run->status === CatalogSyncRun::STATUS_CANCELLED) {
                return;
            }

            $run->update([
                'status' => CatalogSyncRun::STATUS_FAILED,
                'processed_items' => $this->processedItems($meta),
                'failed_items' => max(1, (int) $run->failed_items + 1),
                'last_error' => $exception->getMessage(),
                'meta' => $meta,
                'finished_at' => now(),
                'heartbeat_at' => now(),
            ]);
        }
    }

    public function failed(Throwable $exception): void
    {
        $run = CatalogSyncRun::query()->find($this->runId);

        if (! $run || ! in_array($run->status, CatalogSyncRun::activeStatuses(), true)) {
            return;
        }

        $run->update([
            'status' => CatalogSyncRun::STATUS_FAILED,
            'failed_items' => max(1, (int) $run->failed_items + 1),
            'last_error' => $exception->getMessage(),
            'finished_at' => now(),
            'heartbeat_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $providerConfig
     * @param  array<string, int>  $meta
     */
    private function runFullSnapshot(
        CatalogSyncRun $run,
        GamingDbxApiClient $client,
        GamingDbxCatalogProjector $projector,
        array $providerConfig,
        string $apiKey,
        int $perPage,
        array &$meta,
    ): string {
        $manifestPayload = $client->fetchManifest($providerConfig, $apiKey);
        $manifest = $this->resourceData($manifestPayload);
        $snapshotCursor = trim((string) ($manifest['snapshot_cursor'] ?? ''));

        if ($snapshotCursor === '') {
            throw new RuntimeException('GamingDBX manifest does not contain snapshot_cursor.');
        }

        $studiosCount = (int) ($manifest['studios_count'] ?? Arr::get($manifest, 'counts.studios', 0));
        $gamesCount = (int) ($manifest['games_count'] ?? Arr::get($manifest, 'counts.games', 0));
        $run->update([
            'snapshot_cursor' => $snapshotCursor,
            'total_items' => max(0, $studiosCount + $gamesCount),
            'meta' => array_merge($meta, [
                'schema_version' => $manifest['schema_version'] ?? null,
                'manifest_studios' => $studiosCount,
                'manifest_games' => $gamesCount,
            ]),
            'heartbeat_at' => now(),
        ]);

        $this->importSnapshotCollection(
            run: $run,
            fetchPage: fn (?string $cursor): array => $client->fetchStudiosPage($providerConfig, $apiKey, $cursor, $perPage),
            applyItem: function (array $item) use ($projector, $run, &$meta): void {
                $projector->upsertStudio($item, $run->id, $meta);
            },
            pageCounter: 'studio_pages',
            meta: $meta,
        );

        $this->importSnapshotCollection(
            run: $run,
            fetchPage: fn (?string $cursor): array => $client->fetchGamesPage($providerConfig, $apiKey, $cursor, $perPage),
            applyItem: function (array $item) use ($projector, $run, &$meta): void {
                $projector->upsertGame($item, $run->id, $meta);
            },
            pageCounter: 'game_pages',
            meta: $meta,
        );

        $this->assertNotCancelled($run);
        DB::transaction(function () use ($projector, $run, &$meta): void {
            $projector->deactivateMissingFromFullSnapshot($run->id, $meta);
        });

        return $snapshotCursor;
    }

    /**
     * @param  callable(?string): array<string, mixed>  $fetchPage
     * @param  callable(array<string, mixed>): mixed  $applyItem
     * @param  array<string, int>  $meta
     */
    private function importSnapshotCollection(
        CatalogSyncRun $run,
        callable $fetchPage,
        callable $applyItem,
        string $pageCounter,
        array &$meta,
    ): void {
        $cursor = null;
        $pages = 0;

        do {
            $this->assertNotCancelled($run);
            $payload = $fetchPage($cursor);
            $items = $this->collectionData($payload);
            $pageMeta = $this->collectionMeta($payload);

            DB::transaction(function () use ($items, $applyItem): void {
                foreach ($items as $item) {
                    $applyItem($item);
                }
            });

            $meta['snapshot_items'] += count($items);
            $pages++;
            $meta[$pageCounter] = $pages;
            $cursor = $this->nextCursor($pageMeta);

            if ($this->hasMore($pageMeta) && ($cursor === null || $cursor === '')) {
                throw new RuntimeException('GamingDBX pagination reports more data without a next cursor.');
            }

            $run->update([
                'processed_items' => $this->processedItems($meta),
                'meta' => $meta,
                'heartbeat_at' => now(),
            ]);

            if ($pages >= 10_000) {
                throw new RuntimeException('GamingDBX pagination exceeded the safety limit.');
            }
        } while ($this->hasMore($pageMeta));
    }

    /**
     * @param  array<string, mixed>  $providerConfig
     * @param  array<string, int>  $meta
     */
    private function applyChanges(
        CatalogSyncRun $run,
        GamingDbxApiClient $client,
        GamingDbxCatalogProjector $projector,
        array $providerConfig,
        string $apiKey,
        string $cursor,
        int $perPage,
        array &$meta,
    ): string {
        $pages = 0;

        do {
            $this->assertNotCancelled($run);
            $payload = $client->fetchChangesPage($providerConfig, $apiKey, $cursor, $perPage);
            $events = $this->collectionData($payload);
            $pageMeta = $this->collectionMeta($payload);

            DB::transaction(function () use ($events, $projector, $run, &$meta): void {
                foreach ($events as $event) {
                    $this->applyChangeEvent($event, $projector, $run->id, $meta);
                    $meta['change_events']++;
                }
            });

            $nextCursor = $this->nextCursor($pageMeta);

            if ($this->hasMore($pageMeta) && ($nextCursor === null || $nextCursor === '')) {
                throw new RuntimeException('GamingDBX change feed reports more data without a next cursor.');
            }

            if ($nextCursor !== null && $nextCursor !== '') {
                $cursor = $nextCursor;
            }

            $pages++;
            $meta['change_pages'] = $pages;
            $run->update([
                'processed_items' => $this->processedItems($meta),
                'meta' => $meta,
                'heartbeat_at' => now(),
            ]);

            if ($pages >= 10_000) {
                throw new RuntimeException('GamingDBX change feed exceeded the safety limit.');
            }
        } while ($this->hasMore($pageMeta));

        return $cursor;
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<string, int>  $meta
     */
    private function applyChangeEvent(array $event, GamingDbxCatalogProjector $projector, int $runId, array &$meta): void
    {
        $action = mb_strtolower(trim((string) ($event['action'] ?? $event['operation'] ?? $event['event'] ?? '')));
        $resource = mb_strtolower(trim((string) ($event['resource_type'] ?? $event['entity_type'] ?? '')));
        $compoundType = mb_strtolower(trim((string) ($event['type'] ?? '')));

        if ($compoundType !== '') {
            if ($action === '') {
                $action = str_contains($compoundType, 'delete') ? 'delete' : (str_contains($compoundType, 'upsert') ? 'upsert' : '');
            }
            if ($resource === '') {
                $resource = str_contains($compoundType, 'studio') ? 'studio' : (str_contains($compoundType, 'game') ? 'game' : '');
            }
        }

        $resource = match ($resource) {
            'studios' => 'studio',
            'games' => 'game',
            default => $resource,
        };

        $snapshot = $event['data'] ?? $event['resource_snapshot'] ?? $event['snapshot'] ?? $event['payload'] ?? null;

        if ($action === 'upsert' && is_array($snapshot)) {
            if ($resource === 'studio') {
                $projector->upsertStudio($snapshot, $runId, $meta);

                return;
            }

            if ($resource === 'game') {
                $projector->upsertGame($snapshot, $runId, $meta);

                return;
            }
        }

        if ($action === 'delete') {
            $uuid = trim((string) ($event['uuid'] ?? (is_array($snapshot) ? ($snapshot['uuid'] ?? '') : '')));
            $projector->tombstone($resource, $uuid, $meta);

            return;
        }

        throw new RuntimeException('GamingDBX returned an unsupported change event shape.');
    }

    private function latestCommittedCursor(CatalogSyncRun $run): ?string
    {
        $cursor = CatalogSyncRun::query()
            ->where('provider_id', $run->provider_id)
            ->where('id', '<', $run->id)
            ->where('status', CatalogSyncRun::STATUS_COMPLETED)
            ->whereNotNull('committed_cursor')
            ->latest('id')
            ->value('committed_cursor');

        return is_string($cursor) ? $cursor : null;
    }

    private function assertNotCancelled(CatalogSyncRun $run): void
    {
        $run->refresh();

        if ($run->status !== CatalogSyncRun::STATUS_CANCELLING) {
            return;
        }

        $run->update([
            'status' => CatalogSyncRun::STATUS_CANCELLED,
            'cancelled_at' => $run->cancelled_at ?? now(),
            'finished_at' => now(),
            'heartbeat_at' => now(),
        ]);

        throw new RuntimeException('GamingDBX sync was cancelled.');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function resourceData(array $payload): array
    {
        return is_array($payload['data'] ?? null) && ! array_is_list($payload['data'])
            ? $payload['data']
            : $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, array<string, mixed>>
     */
    private function collectionData(array $payload): array
    {
        $items = $payload['data'] ?? null;

        if (! is_array($items) || ! array_is_list($items)) {
            throw new RuntimeException('GamingDBX collection response does not contain a data array.');
        }

        foreach ($items as $item) {
            if (! is_array($item)) {
                throw new RuntimeException('GamingDBX collection contains an invalid item.');
            }
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function collectionMeta(array $payload): array
    {
        return is_array($payload['meta'] ?? null) ? $payload['meta'] : [];
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function hasMore(array $meta): bool
    {
        return (bool) ($meta['has_more'] ?? false);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function nextCursor(array $meta): ?string
    {
        $cursor = $meta['next_cursor'] ?? null;

        return is_string($cursor) && trim($cursor) !== '' ? $cursor : null;
    }

    /**
     * @return array<string, int>
     */
    private function emptyMeta(): array
    {
        return [
            'studio_pages' => 0,
            'game_pages' => 0,
            'change_pages' => 0,
            'change_events' => 0,
            'snapshot_items' => 0,
            'created_studios' => 0,
            'updated_studios' => 0,
            'deleted_studios' => 0,
            'created_source_games' => 0,
            'updated_source_games' => 0,
            'deleted_games' => 0,
            'created_publishers' => 0,
            'created_games' => 0,
            'matched_games' => 0,
            'created_categories' => 0,
        ];
    }

    /**
     * @param  array<string, int>  $meta
     */
    private function processedItems(array $meta): int
    {
        return $meta['snapshot_items'] + $meta['change_events'];
    }
}
