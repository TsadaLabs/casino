<?php

namespace App\Jobs;

use App\Models\Provider;
use App\Models\SlotegratorSyncRun;
use App\Services\SlotegratorApiClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

class SyncSlotegratorGamesJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(private readonly int $runId)
    {
    }

    public int $tries = 1;

    public int $timeout = 240;

    public bool $failOnTimeout = true;

    public function handle(SlotegratorApiClient $client): void
    {
        $run = SlotegratorSyncRun::query()->find($this->runId);

        if (! $run) {
            return;
        }

        if ($run->resource !== null && $run->resource !== SlotegratorSyncRun::RESOURCE_GAMES) {
            return;
        }

        $run->update([
            'status' => SlotegratorSyncRun::STATUS_RUNNING,
            'started_at' => $run->started_at ?? now(),
            'finished_at' => null,
            'cancelled_at' => null,
            'last_error' => null,
            'heartbeat_at' => now(),
        ]);

        try {
            $provider = Provider::query()->where('slug', 'slotegrator')->first();

            if (! $provider || ! is_array($provider->config) || ! is_array($provider->config['slotegrator'] ?? null)) {
                throw new \RuntimeException('Slotegrator provider config is not configured.');
            }

            $providerConfig = $provider->config['slotegrator'];
            $page = 1;
            $perPage = max(1, min(50, (int) $run->per_page));
            $seenGameUuids = [];
            $upsertedItems = 0;

            while (true) {
                $run->refresh();

                if ($run->status === SlotegratorSyncRun::STATUS_CANCELLING) {
                    $run->update([
                        'status' => SlotegratorSyncRun::STATUS_CANCELLED,
                        'cancelled_at' => $run->cancelled_at ?? now(),
                        'finished_at' => now(),
                        'heartbeat_at' => now(),
                    ]);

                    return;
                }

                $payload = $client->fetchGamesPage($providerConfig, $page, $perPage);
                $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];
                $meta = is_array($payload['_meta'] ?? null) ? $payload['_meta'] : [];

                $seenPageUuids = $this->extractGameUuids($items);
                foreach ($seenPageUuids as $uuid) {
                    $seenGameUuids[$uuid] = true;
                }

                $upsertedItems += $this->syncItems($items);

                $processedItems = (int) $run->processed_items + count($items);

                $run->update([
                    'current_page' => $page,
                    'processed_items' => $processedItems,
                    'total_items' => (int) Arr::get($meta, 'totalCount', $run->total_items),
                    'meta' => [
                        'current_page' => (int) Arr::get($meta, 'currentPage', $page),
                        'page_count' => (int) Arr::get($meta, 'pageCount', $page),
                        'per_page' => (int) Arr::get($meta, 'perPage', $perPage),
                        'seen_items' => count($seenGameUuids),
                        'upserted_items' => $upsertedItems,
                        'deactivated_items' => 0,
                    ],
                    'heartbeat_at' => now(),
                ]);

                $pageCount = (int) Arr::get($meta, 'pageCount', 0);
                $currentPage = (int) Arr::get($meta, 'currentPage', $page);

                if ($pageCount > 0 && $currentPage >= $pageCount) {
                    break;
                }

                if (count($items) === 0) {
                    break;
                }

                $page++;
            }

            $deactivatedItems = $this->deactivateMissingGames(array_keys($seenGameUuids));

            $run->update([
                'status' => SlotegratorSyncRun::STATUS_COMPLETED,
                'meta' => [
                    'current_page' => $page,
                    'page_count' => $page,
                    'per_page' => $perPage,
                    'seen_items' => count($seenGameUuids),
                    'upserted_items' => $upsertedItems,
                    'deactivated_items' => $deactivatedItems,
                ],
                'finished_at' => now(),
                'heartbeat_at' => now(),
            ]);
        } catch (Throwable $exception) {
            $this->markRunFailed($run, $exception);
        }
    }

    public function failed(Throwable $exception): void
    {
        $run = SlotegratorSyncRun::query()->find($this->runId);

        if (! $run || ! $run->isActive()) {
            return;
        }

        $this->markRunFailed($run, $exception);
    }

    private function markRunFailed(SlotegratorSyncRun $run, Throwable $exception): void
    {
        $run->update([
            'status' => SlotegratorSyncRun::STATUS_FAILED,
            'last_error' => $exception->getMessage(),
            'failed_items' => (int) $run->failed_items + 1,
            'finished_at' => now(),
            'heartbeat_at' => now(),
        ]);
    }

    /**
     * @param array<int, array<string, mixed>> $items
     */
    private function syncItems(array $items): int
    {
        if ($items === []) {
            return 0;
        }

        $now = Carbon::now();
        $gameRows = [];

        DB::connection('slotegrator')->transaction(function () use ($items, $now, &$gameRows): void {
            foreach ($items as $item) {
                $uuid = (string) ($item['uuid'] ?? '');

                if ($uuid === '') {
                    continue;
                }

                $gameRows[] = [
                    'uuid' => $uuid,
                    'name' => (string) ($item['name'] ?? ''),
                    'image' => isset($item['image']) ? (string) $item['image'] : null,
                    'type' => isset($item['type']) ? (string) $item['type'] : null,
                    'provider' => isset($item['provider']) ? (string) $item['provider'] : null,
                    'technology' => isset($item['technology']) ? (string) $item['technology'] : null,
                    'has_lobby' => (bool) ($item['has_lobby'] ?? false),
                    'is_mobile' => (bool) ($item['is_mobile'] ?? false),
                    'has_freespins' => (bool) ($item['has_freespins'] ?? false),
                    'has_tables' => (bool) ($item['has_tables'] ?? false),
                    'freespin_valid_until_full_day' => (bool) ($item['freespin_valid_until_full_day'] ?? false),
                    'label' => isset($item['label']) ? (string) $item['label'] : null,
                    'parameters' => isset($item['parameters']) && is_array($item['parameters']) ? json_encode($item['parameters']) : null,
                    'is_active' => true,
                    'source_payload_hash' => hash('sha256', json_encode($item) ?: ''),
                    'synced_at' => $now,
                    'updated_at' => $now,
                    'created_at' => $now,
                ];

                DB::connection('slotegrator')->table('slotegrator_game_tags')->where('game_uuid', $uuid)->delete();
                DB::connection('slotegrator')->table('slotegrator_game_images')->where('game_uuid', $uuid)->delete();
                DB::connection('slotegrator')->table('slotegrator_related_games')->where('game_uuid', $uuid)->delete();

                $tags = is_array($item['tags'] ?? null) ? $item['tags'] : [];
                $images = is_array($item['images'] ?? null) ? $item['images'] : [];
                $relatedGames = is_array($item['related_games'] ?? null) ? $item['related_games'] : [];

                $tagRows = [];
                foreach ($tags as $tag) {
                    if (! is_array($tag) || ! isset($tag['code'])) {
                        continue;
                    }

                    $tagRows[] = [
                        'game_uuid' => $uuid,
                        'code' => (string) $tag['code'],
                        'label' => isset($tag['label']) ? (string) $tag['label'] : null,
                        'category' => isset($tag['category']) && is_array($tag['category']) ? json_encode($tag['category']) : null,
                        'source_payload_hash' => hash('sha256', json_encode($tag) ?: ''),
                        'synced_at' => $now,
                        'updated_at' => $now,
                        'created_at' => $now,
                    ];
                }

                if ($tagRows !== []) {
                    DB::connection('slotegrator')->table('slotegrator_game_tags')->insert($tagRows);
                }

                $imageRows = [];
                foreach ($images as $image) {
                    if (! is_array($image) || ! isset($image['url'])) {
                        continue;
                    }

                    $imageRows[] = [
                        'game_uuid' => $uuid,
                        'name' => isset($image['name']) ? (string) $image['name'] : '',
                        'file' => isset($image['file']) ? (string) $image['file'] : null,
                        'url' => (string) $image['url'],
                        'type' => isset($image['type']) ? (string) $image['type'] : null,
                        'position' => (int) ($image['position'] ?? 0),
                        'source_payload_hash' => hash('sha256', json_encode($image) ?: ''),
                        'synced_at' => $now,
                        'updated_at' => $now,
                        'created_at' => $now,
                    ];
                }

                if ($imageRows !== []) {
                    DB::connection('slotegrator')->table('slotegrator_game_images')->insert($imageRows);
                }

                $relatedRows = [];
                $seenRelatedUuids = [];
                foreach ($relatedGames as $relatedGame) {
                    if (! is_array($relatedGame) || ! isset($relatedGame['uuid'])) {
                        continue;
                    }

                    $relatedUuid = trim((string) $relatedGame['uuid']);

                    if ($relatedUuid === '' || isset($seenRelatedUuids[$relatedUuid])) {
                        continue;
                    }

                    $seenRelatedUuids[$relatedUuid] = true;

                    $relatedRows[] = [
                        'game_uuid' => $uuid,
                        'related_uuid' => $relatedUuid,
                        'is_mobile' => (bool) ($relatedGame['is_mobile'] ?? false),
                        'source_payload_hash' => hash('sha256', json_encode($relatedGame) ?: ''),
                        'synced_at' => $now,
                        'updated_at' => $now,
                        'created_at' => $now,
                    ];
                }

                if ($relatedRows !== []) {
                    DB::connection('slotegrator')->table('slotegrator_related_games')->insert($relatedRows);
                }
            }

            if ($gameRows !== []) {
                DB::connection('slotegrator')->table('slotegrator_games')->upsert(
                    $gameRows,
                    ['uuid'],
                    [
                        'name',
                        'image',
                        'type',
                        'provider',
                        'technology',
                        'has_lobby',
                        'is_mobile',
                        'has_freespins',
                        'has_tables',
                        'freespin_valid_until_full_day',
                        'label',
                        'parameters',
                        'is_active',
                        'source_payload_hash',
                        'synced_at',
                        'updated_at',
                    ],
                );
            }
        });

        return count($gameRows);
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array<int, string>
     */
    private function extractGameUuids(array $items): array
    {
        $seen = [];

        foreach ($items as $item) {
            $uuid = trim((string) ($item['uuid'] ?? ''));

            if ($uuid === '') {
                continue;
            }

            $seen[$uuid] = true;
        }

        return array_keys($seen);
    }

    /**
     * @param array<int, string> $seenGameUuids
     */
    private function deactivateMissingGames(array $seenGameUuids): int
    {
        $query = DB::connection('slotegrator')->table('slotegrator_games')
            ->where('is_active', true);

        if ($seenGameUuids !== []) {
            $query->whereNotIn('uuid', $seenGameUuids);
        }

        return $query->update([
            'is_active' => false,
            'updated_at' => now(),
        ]);
    }
}
