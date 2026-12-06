<?php

namespace App\Jobs;

use App\Models\Category;
use App\Models\Currency;
use App\Models\Game;
use App\Models\Provider;
use App\Models\Publisher;
use App\Models\SlotegratorGame;
use App\Models\SlotegratorSyncRun;
use App\Services\SlotegratorApiClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class LinkSlotegratorCatalogJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(private readonly int $runId) {}

    private const IMAGE_DISPATCH_BATCH_SIZE = 30;

    public int $tries = 1;

    public function failed(Throwable $exception): void
    {
        $run = SlotegratorSyncRun::query()->find($this->runId);

        if (! $run) {
            return;
        }

        $isCancelling = $run->status === SlotegratorSyncRun::STATUS_CANCELLING;
        $errorId = (string) Str::uuid();

        $run->update([
            'status' => $isCancelling
                ? SlotegratorSyncRun::STATUS_CANCELLED
                : SlotegratorSyncRun::STATUS_FAILED,
            'last_error' => $exception->getMessage(),
            'failed_items' => max((int) $run->failed_items, 1),
            'cancelled_at' => $isCancelling ? ($run->cancelled_at ?? now()) : $run->cancelled_at,
            'finished_at' => now(),
            'heartbeat_at' => now(),
        ]);

        Log::error('admin.slotegrator.catalog_link_job_failed', [
            'error_id' => $errorId,
            'run_id' => $this->runId,
            'status_before' => $run->status,
            'status_final' => $isCancelling
                ? SlotegratorSyncRun::STATUS_CANCELLED
                : SlotegratorSyncRun::STATUS_FAILED,
            'message' => $exception->getMessage(),
        ]);
    }

    public function handle(SlotegratorApiClient $client): void
    {
        $run = SlotegratorSyncRun::query()->find($this->runId);

        if (! $run || $run->resource !== SlotegratorSyncRun::RESOURCE_CATALOG_LINK) {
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

        $totalItems = SlotegratorGame::query()
            ->where('is_active', true)
            ->count();
        $processedItems = 0;
        $failedItems = 0;
        $currentPage = 1;
        $perPage = max(1, (int) ($run->per_page ?? 100));

        $meta = [
            'created_games' => 0,
            'linked_games' => 0,
            'created_images' => 0,
            'image_failures' => 0,
            'image_batches' => 0,
            'image_jobs_dispatched' => 0,
            'created_publishers' => 0,
            'created_categories' => 0,
            'games_provider_assigned' => 0,
            'games_currencies_synced' => 0,
            'games_currency_sync_skipped' => 0,
            'missing_limit_currencies' => 0,
            'skipped_items' => 0,
        ];

        $run->update([
            'per_page' => $perPage,
            'current_page' => $currentPage,
            'processed_items' => 0,
            'failed_items' => 0,
            'total_items' => $totalItems,
            'meta' => $meta,
            'heartbeat_at' => now(),
        ]);

        if ($totalItems === 0) {
            $run->update([
                'status' => SlotegratorSyncRun::STATUS_COMPLETED,
                'finished_at' => now(),
                'heartbeat_at' => now(),
            ]);

            return;
        }

        try {
            $provider = $this->resolveActiveSlotegratorProvider();
            $providerConfig = $this->resolveSlotegratorConfig($provider);
            $providerCurrencyMap = $this->buildProviderCurrencyMap($client, $providerConfig, $meta);
            $providerCurrencyIds = $this->resolveProviderCurrencyIds($providerCurrencyMap, $meta);

            SlotegratorGame::query()
                ->where('is_active', true)
                ->orderBy('id')
                ->chunkById($perPage, function ($games) use (&$processedItems, &$failedItems, &$currentPage, &$meta, $provider, $providerCurrencyIds) {
                    $run = SlotegratorSyncRun::query()->find($this->runId);

                    if (! $run) {
                        return false;
                    }

                    if ($run->status === SlotegratorSyncRun::STATUS_CANCELLING) {
                        $run->update([
                            'status' => SlotegratorSyncRun::STATUS_CANCELLED,
                            'cancelled_at' => $run->cancelled_at ?? now(),
                            'finished_at' => now(),
                            'heartbeat_at' => now(),
                            'meta' => $meta,
                        ]);

                        return false;
                    }

                    $pendingImages = [];

                    foreach ($games as $slotegratorGame) {
                        try {
                            $this->linkGame($slotegratorGame, $provider->id, $providerCurrencyIds, $pendingImages, $meta);
                        } catch (\Throwable $exception) {
                            $failedItems++;

                            Log::warning('admin.slotegrator.catalog_link_item_failed', [
                                'run_id' => $this->runId,
                                'slotegrator_game_id' => $slotegratorGame->id,
                                'slotegrator_uuid' => $slotegratorGame->uuid,
                                'message' => $exception->getMessage(),
                            ]);
                        }

                        $processedItems++;
                    }

                    $this->syncGameImagesBatch($pendingImages, $meta);

                    $run->update([
                        'current_page' => $currentPage,
                        'processed_items' => $processedItems,
                        'failed_items' => $failedItems,
                        'meta' => $meta,
                        'heartbeat_at' => now(),
                    ]);

                    $currentPage++;

                    return null;
                });

            $run = SlotegratorSyncRun::query()->find($this->runId);

            if (! $run) {
                return;
            }

            if ($run->status === SlotegratorSyncRun::STATUS_CANCELLED) {
                return;
            }

            if ($run->status === SlotegratorSyncRun::STATUS_CANCELLING) {
                $run->update([
                    'status' => SlotegratorSyncRun::STATUS_CANCELLED,
                    'cancelled_at' => $run->cancelled_at ?? now(),
                    'finished_at' => now(),
                    'heartbeat_at' => now(),
                    'meta' => $meta,
                ]);

                return;
            }

            $run->update([
                'processed_items' => $processedItems,
                'failed_items' => $failedItems,
                'meta' => $meta,
                'heartbeat_at' => now(),
            ]);

            $runToken = sprintf('slotegrator-run:%d', $this->runId);
            if (($meta['image_jobs_dispatched'] ?? 0) > 0) {
                FinalizeSlotegratorCatalogLinkRunJob::dispatch($this->runId, $runToken)
                    ->onQueue('default')
                    ->delay(now()->addSeconds(5));

                return;
            }

            $run->update([
                'status' => SlotegratorSyncRun::STATUS_COMPLETED,
                'finished_at' => now(),
                'heartbeat_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            $run = SlotegratorSyncRun::query()->find($this->runId);

            if (! $run) {
                return;
            }

            $run->update([
                'status' => SlotegratorSyncRun::STATUS_FAILED,
                'last_error' => $exception->getMessage(),
                'failed_items' => max((int) $run->failed_items, $failedItems + 1),
                'processed_items' => max((int) $run->processed_items, $processedItems),
                'meta' => $meta,
                'finished_at' => now(),
                'heartbeat_at' => now(),
            ]);
        }
    }

    /**
     * @param  array<string, array<int, int>>  $providerCurrencyIds
     * @param  array<int, array{game: Game, source_url: string|null}>  $pendingImages
     * @param  array<string, int>  $meta
     */
    private function linkGame(
        SlotegratorGame $slotegratorGame,
        int $providerId,
        array $providerCurrencyIds,
        array &$pendingImages,
        array &$meta,
    ): void {
        $normalizedName = $this->normalizeGameName($slotegratorGame->name);

        if ($normalizedName === '') {
            $meta['skipped_items']++;

            return;
        }

        $publisher = $this->resolvePublisher($slotegratorGame->provider, $meta);
        $category = $this->resolveCategory($slotegratorGame->type, $meta);

        $game = Game::query()->where('name', $normalizedName)->first();

        if (! $game) {
            $game = $this->createGame($normalizedName, $publisher->id, $providerId);
            $meta['created_games']++;
            $meta['games_provider_assigned']++;
        } else {
            $dirty = false;

            if ((int) $game->provider_id !== $providerId) {
                $game->provider_id = $providerId;
                $dirty = true;
                $meta['games_provider_assigned']++;
            }

            if ((int) $game->publisher_id !== (int) $publisher->id) {
                $game->publisher_id = $publisher->id;
                $dirty = true;
            }

            if ($dirty) {
                $game->save();
            }
        }

        if ($category) {
            $game->categories()->syncWithoutDetaching([$category->id]);
        }

        $this->syncGameCurrencies($game, $slotegratorGame->provider, $providerCurrencyIds, $meta);

        if ((int) $slotegratorGame->game_id !== (int) $game->id) {
            $slotegratorGame->forceFill(['game_id' => $game->id])->save();
        }

        $pendingImages[] = [
            'game' => $game,
            'source_url' => $slotegratorGame->image,
        ];

        $meta['linked_games']++;
    }

    /**
     * @param  array<int, array{game: Game, source_url: string|null}>  $pendingImages
     * @param  array<string, int>  $meta
     */
    private function syncGameImagesBatch(array $pendingImages, array &$meta): void
    {
        $downloadQueue = [];

        foreach ($pendingImages as $item) {
            $game = $item['game'];

            $sourceUrl = $this->normalizeSourceUrl($item['source_url']);

            if ($sourceUrl === null) {
                continue;
            }

            $sourceHash = hash('sha256', $sourceUrl);

            $existingImage = $game->images()
                ->whereHas('variants', fn ($query) => $query->where('url', 'like', '%/'.$sourceHash.'.%'))
                ->first();

            if ($existingImage) {
                continue;
            }

            $downloadQueue[] = [
                'game_id' => (int) $game->id,
                'source_url' => $sourceUrl,
                'source_hash' => $sourceHash,
            ];
        }

        if ($downloadQueue === []) {
            return;
        }

        foreach (array_chunk($downloadQueue, self::IMAGE_DISPATCH_BATCH_SIZE) as $batch) {
            foreach ($batch as $item) {
                SyncSlotegratorGameImageJob::dispatch(
                    runId: $this->runId,
                    gameId: $item['game_id'],
                    sourceUrl: $item['source_url'],
                    sourceHash: $item['source_hash'],
                    runToken: sprintf('slotegrator-run:%d', $this->runId),
                )->onQueue('slotegrator-images');

                $meta['image_jobs_dispatched']++;
            }

            $meta['image_batches']++;
        }
    }

    private function normalizeSourceUrl(?string $sourceImageUrl): ?string
    {
        $sourceUrl = trim((string) $sourceImageUrl);

        if ($sourceUrl === '') {
            return null;
        }

        if (filter_var($sourceUrl, FILTER_VALIDATE_URL)) {
            return $sourceUrl;
        }

        // Slotegrator URLs may contain raw spaces in path segments.
        $spaceEscaped = str_replace(' ', '%20', $sourceUrl);

        if (filter_var($spaceEscaped, FILTER_VALIDATE_URL)) {
            return $spaceEscaped;
        }

        $parts = parse_url($sourceUrl);

        if ($parts === false) {
            return null;
        }

        $scheme = $parts['scheme'] ?? null;
        $host = $parts['host'] ?? null;

        if (! is_string($scheme) || $scheme === '' || ! is_string($host) || $host === '') {
            return null;
        }

        $userInfo = '';

        if (isset($parts['user']) && $parts['user'] !== '') {
            $userInfo = rawurlencode((string) $parts['user']);

            if (isset($parts['pass']) && $parts['pass'] !== '') {
                $userInfo .= ':'.rawurlencode((string) $parts['pass']);
            }

            $userInfo .= '@';
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        $rawPath = (string) ($parts['path'] ?? '');
        $hasTrailingSlash = str_ends_with($rawPath, '/');
        $segments = array_filter(explode('/', trim($rawPath, '/')), static fn (string $segment): bool => $segment !== '');
        $encodedSegments = array_map(static fn (string $segment): string => rawurlencode(rawurldecode($segment)), $segments);

        $path = '/';
        if (count($encodedSegments) > 0) {
            $path .= implode('/', $encodedSegments);

            if ($hasTrailingSlash) {
                $path .= '/';
            }
        }

        $query = isset($parts['query']) ? '?'.$parts['query'] : '';
        $fragment = isset($parts['fragment']) ? '#'.$parts['fragment'] : '';

        $normalized = sprintf('%s://%s%s%s%s%s%s', $scheme, $userInfo, $host, $port, $path, $query, $fragment);
        if (! filter_var($normalized, FILTER_VALIDATE_URL)) {
            return null;
        }

        return $normalized;
    }

    private function normalizeGameName(string $name): string
    {
        $normalized = preg_replace('/ Mobile$/', '', $name) ?? $name;

        return trim($normalized);
    }

    private function normalizeCategoryName(?string $name): string
    {
        $normalized = trim((string) $name);

        if ($normalized === '') {
            return '';
        }

        return Str::ucfirst(mb_strtolower($normalized));
    }

    private function normalizeProviderKey(?string $providerName): string
    {
        return mb_strtolower(trim((string) $providerName));
    }

    /**
     * @param  array<string, int>  $meta
     */
    private function resolvePublisher(?string $providerName, array &$meta): Publisher
    {
        $name = trim((string) $providerName);

        if ($name === '') {
            $name = 'Unknown';
        }

        $publisher = Publisher::query()->where('name', $name)->first();

        if ($publisher) {
            return $publisher;
        }

        try {
            $publisher = Publisher::query()->create([
                'name' => $name,
                'slug' => $this->buildUniqueSlug(Publisher::class, $name),
                'image_url' => null,
            ]);
        } catch (QueryException $exception) {
            if (! $this->isUniqueViolation($exception)) {
                throw $exception;
            }

            $publisher = Publisher::query()->where('name', $name)->first();

            if (! $publisher) {
                throw $exception;
            }
        }

        $meta['created_publishers']++;

        return $publisher;
    }

    /**
     * @param  array<string, int>  $meta
     */
    private function resolveCategory(?string $type, array &$meta): ?Category
    {
        $name = $this->normalizeCategoryName($type);

        if ($name === '') {
            return null;
        }

        $category = Category::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($category) {
            return $category;
        }

        try {
            $category = Category::query()->create([
                'name' => $name,
                'slug' => $this->buildUniqueSlug(Category::class, $name),
                'image_url' => null,
            ]);
        } catch (QueryException $exception) {
            if (! $this->isUniqueViolation($exception)) {
                throw $exception;
            }

            $category = Category::query()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->first();

            if (! $category) {
                throw $exception;
            }
        }

        $meta['created_categories']++;

        return $category;
    }

    private function createGame(string $name, int $publisherId, int $providerId): Game
    {
        try {
            return Game::query()->create([
                'provider_id' => $providerId,
                'publisher_id' => $publisherId,
                'name' => $name,
                'slug' => $this->buildUniqueSlug(Game::class, $name),
            ]);
        } catch (QueryException $exception) {
            if (! $this->isUniqueViolation($exception)) {
                throw $exception;
            }

            $game = Game::query()->where('name', $name)->first();

            if ($game) {
                return $game;
            }

            throw $exception;
        }
    }

    /**
     * @param  array<string, array<int, int>>  $providerCurrencyIds
     * @param  array<string, int>  $meta
     */
    private function syncGameCurrencies(Game $game, ?string $gameProviderName, array $providerCurrencyIds, array &$meta): void
    {
        $providerKey = $this->normalizeProviderKey($gameProviderName);

        if ($providerKey === '' || ! array_key_exists($providerKey, $providerCurrencyIds)) {
            $meta['games_currency_sync_skipped']++;

            return;
        }

        $currencyIds = $providerCurrencyIds[$providerKey];

        if ($currencyIds === []) {
            $meta['games_currency_sync_skipped']++;

            return;
        }

        $game->currencies()->sync($currencyIds);
        $meta['games_currencies_synced']++;
    }

    private function resolveActiveSlotegratorProvider(): Provider
    {
        $provider = Provider::query()
            ->where('slug', 'slotegrator')
            ->where('type', Provider::TYPE_GAME)
            ->where('is_active', true)
            ->first();

        if (! $provider) {
            throw new RuntimeException('Active Slotegrator game provider is not configured.');
        }

        return $provider;
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveSlotegratorConfig(Provider $provider): array
    {
        if (! is_array($provider->config) || ! is_array($provider->config['slotegrator'] ?? null)) {
            throw new RuntimeException('Slotegrator provider config is not configured.');
        }

        return $provider->config['slotegrator'];
    }

    /**
     * @param  array<string, mixed>  $providerConfig
     * @param  array<string, int>  $meta
     * @return array<string, array<string, bool>>
     */
    private function buildProviderCurrencyMap(SlotegratorApiClient $client, array $providerConfig, array &$meta): array
    {
        $payload = $client->fetchLimits($providerConfig);
        $providerCurrencies = [];

        foreach ($payload as $item) {
            if (! is_array($item)) {
                continue;
            }

            $currencyCode = strtoupper(trim((string) ($item['currency'] ?? '')));

            if ($currencyCode === '') {
                continue;
            }

            $providers = $item['providers'] ?? [];
            if (! is_array($providers)) {
                continue;
            }

            foreach ($providers as $providerName) {
                $providerKey = $this->normalizeProviderKey(is_string($providerName) ? $providerName : null);

                if ($providerKey === '') {
                    continue;
                }

                if (! array_key_exists($providerKey, $providerCurrencies)) {
                    $providerCurrencies[$providerKey] = [];
                }

                $providerCurrencies[$providerKey][$currencyCode] = true;
            }
        }

        return $providerCurrencies;
    }

    /**
     * @param  array<string, array<string, bool>>  $providerCurrencyMap
     * @param  array<string, int>  $meta
     * @return array<string, array<int, int>>
     */
    private function resolveProviderCurrencyIds(array $providerCurrencyMap, array &$meta): array
    {
        $allCodes = [];

        foreach ($providerCurrencyMap as $codesByProvider) {
            $allCodes = array_merge($allCodes, array_keys($codesByProvider));
        }

        $allCodes = array_values(array_unique($allCodes));

        if ($allCodes === []) {
            return [];
        }

        $currencyIdByCode = Currency::query()
            ->whereIn('code', $allCodes)
            ->get(['id', 'code'])
            ->mapWithKeys(static fn (Currency $currency): array => [strtoupper($currency->code) => (int) $currency->id])
            ->all();

        $missingCodes = array_diff($allCodes, array_keys($currencyIdByCode));
        if ($missingCodes !== []) {
            $meta['missing_limit_currencies'] += count($missingCodes);

            Log::warning('admin.slotegrator.catalog_link_missing_currencies', [
                'run_id' => $this->runId,
                'missing_codes' => array_values($missingCodes),
            ]);
        }

        $providerCurrencyIds = [];

        foreach ($providerCurrencyMap as $providerKey => $codesByProvider) {
            $ids = [];

            foreach (array_keys($codesByProvider) as $code) {
                if (! array_key_exists($code, $currencyIdByCode)) {
                    continue;
                }

                $ids[] = $currencyIdByCode[$code];
            }

            $providerCurrencyIds[$providerKey] = array_values(array_unique($ids));
        }

        return $providerCurrencyIds;
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function buildUniqueSlug(string $modelClass, string $source): string
    {
        $baseSlug = Str::slug($source);
        $baseSlug = $baseSlug !== '' ? $baseSlug : 'item';
        $slug = $baseSlug;
        $suffix = 1;

        while ($modelClass::query()->where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');

        return in_array($sqlState, ['23000', '23505'], true);
    }
}
