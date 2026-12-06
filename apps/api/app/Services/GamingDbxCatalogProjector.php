<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Game;
use App\Models\GamingDbxGame;
use App\Models\GamingDbxStudio;
use App\Models\Publisher;
use App\Models\SlotegratorGame;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use RuntimeException;

class GamingDbxCatalogProjector
{
    public function __construct(private readonly GameImageService $gameImages) {}

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, int>  $meta
     */
    public function upsertStudio(array $item, int $runId, array &$meta): GamingDbxStudio
    {
        $uuid = $this->requiredUuid($item, 'studio');
        $name = trim((string) ($item['name'] ?? ''));
        $slug = trim((string) ($item['slug'] ?? ''));

        if ($name === '' || $slug === '') {
            throw new RuntimeException("GamingDBX studio {$uuid} is missing name or slug.");
        }

        $sourceHash = $this->payloadHash($item);
        $source = GamingDbxStudio::query()->where('uuid', $uuid)->first();
        $isNewSource = $source === null;
        $sourceChanged = $source === null || $source->source_payload_hash !== $sourceHash || ! $source->is_active;

        $source ??= new GamingDbxStudio(['uuid' => $uuid]);
        $source->fill([
            'last_seen_run_id' => $runId,
            'name' => $name,
            'slug' => $slug,
            'about' => $this->nullableString($item['about'] ?? null),
            'website_url' => $this->nullableString($item['website_url'] ?? null),
            'logo_url' => $this->nullableString($item['logo_url'] ?? null),
            'logo_background_color' => $this->nullableString($item['logo_background_color'] ?? null),
            'social_links' => is_array($item['social_links'] ?? null) ? $item['social_links'] : null,
            'is_active' => true,
            'source_updated_at' => $item['updated_at'] ?? null,
            'synced_at' => now(),
            'tombstoned_at' => null,
            'source_payload_hash' => $sourceHash,
        ]);

        $publisher = $source->publisher_id ? Publisher::query()->find($source->publisher_id) : null;
        $publisher ??= Publisher::query()
            ->whereRaw('LOWER(slug) = ?', [mb_strtolower($slug)])
            ->orWhereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if (! $publisher) {
            $publisher = Publisher::query()->create([
                'name' => $name,
                'slug' => $this->buildUniqueSlug(Publisher::class, $slug),
                'image_url' => $this->nullableString($item['logo_url'] ?? null),
                'about' => $this->nullableString($item['about'] ?? null),
                'website_url' => $this->nullableString($item['website_url'] ?? null),
                'logo_background_color' => $this->nullableString($item['logo_background_color'] ?? null),
                'social_links' => is_array($item['social_links'] ?? null) ? $item['social_links'] : null,
            ]);
            $meta['created_publishers']++;
        } else {
            $this->fillEmptyPublisherMetadata($publisher, $item);
        }

        $source->publisher_id = $publisher->id;
        $source->save();

        if ($isNewSource) {
            $meta['created_studios']++;
        } elseif ($sourceChanged) {
            $meta['updated_studios']++;
        }

        return $source;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, int>  $meta
     */
    public function upsertGame(array $item, int $runId, array &$meta): GamingDbxGame
    {
        $uuid = $this->requiredUuid($item, 'game');
        $studioUuid = trim((string) ($item['studio_uuid'] ?? ''));
        $name = trim((string) ($item['name'] ?? ''));
        $slug = trim((string) ($item['slug'] ?? ''));
        $publicSlug = trim((string) ($item['public_slug'] ?? $slug));

        if (! Str::isUuid($studioUuid) || $name === '' || $slug === '' || $publicSlug === '') {
            throw new RuntimeException("GamingDBX game {$uuid} has an invalid studio UUID, name, or slug.");
        }

        $studio = GamingDbxStudio::query()->where('uuid', $studioUuid)->first();

        if (! $studio || ! $studio->publisher_id) {
            throw new RuntimeException("GamingDBX game {$uuid} references an unknown studio {$studioUuid}.");
        }

        $sourceHash = $this->payloadHash($item);
        $source = GamingDbxGame::query()->where('uuid', $uuid)->first();
        $isNewSource = $source === null;
        $sourceChanged = $source === null || $source->source_payload_hash !== $sourceHash || ! $source->is_active;

        $source ??= new GamingDbxGame(['uuid' => $uuid]);
        $source->fill([
            'studio_uuid' => $studioUuid,
            'last_seen_run_id' => $runId,
            'name' => $name,
            'slug' => $slug,
            'public_slug' => $publicSlug,
            'description' => $this->nullableString($item['description'] ?? null),
            'game_type' => $this->nullableString($item['game_type'] ?? null),
            'image_url' => $this->nullableString($item['image_url'] ?? null),
            'vertical_image_url' => $this->nullableString($item['vertical_image_url'] ?? null),
            'vertical_image_variants' => is_array($item['vertical_image_variants'] ?? null) ? $item['vertical_image_variants'] : null,
            'is_active' => true,
            'source_updated_at' => $item['updated_at'] ?? null,
            'synced_at' => now(),
            'tombstoned_at' => null,
            'source_payload_hash' => $sourceHash,
        ]);

        $game = $source->game_id ? Game::query()->find($source->game_id) : null;
        $game ??= Game::query()
            ->where('publisher_id', $studio->publisher_id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if (! $game) {
            $game = Game::query()->where('slug', $publicSlug)->first();
        }

        if (! $game) {
            $game = Game::query()->create([
                'provider_id' => null,
                'publisher_id' => $studio->publisher_id,
                'name' => $name,
                'slug' => $this->buildUniqueSlug(Game::class, $publicSlug),
                'description' => $this->nullableString($item['description'] ?? null),
                'game_type' => $this->nullableString($item['game_type'] ?? null),
                'is_active' => true,
            ]);
            $source->is_game_managed = true;
            $meta['created_games']++;
        } else {
            $this->fillGameMetadata($game, $item, (bool) $source->is_game_managed);
            $meta['matched_games']++;
        }

        $source->game_id = $game->id;
        $source->save();

        $this->gameImages->syncVariants(
            $game,
            $this->imageVariants($item),
            (bool) $source->is_game_managed,
        );

        $category = $this->resolveCategory($source->game_type, $meta);
        if ($category) {
            $game->categories()->syncWithoutDetaching([$category->id]);
        }

        if ($isNewSource) {
            $meta['created_source_games']++;
        } elseif ($sourceChanged) {
            $meta['updated_source_games']++;
        }

        return $source;
    }

    /**
     * @param  array<string, int>  $meta
     */
    public function tombstone(string $resource, string $uuid, array &$meta): void
    {
        if (! Str::isUuid($uuid)) {
            throw new RuntimeException('GamingDBX delete event contains an invalid UUID.');
        }

        if ($resource === 'studio') {
            $updated = GamingDbxStudio::query()->where('uuid', $uuid)->update([
                'is_active' => false,
                'tombstoned_at' => now(),
                'synced_at' => now(),
                'updated_at' => now(),
            ]);
            $meta['deleted_studios'] += $updated;

            return;
        }

        if ($resource !== 'game') {
            throw new RuntimeException("Unsupported GamingDBX resource type: {$resource}.");
        }

        $source = GamingDbxGame::query()->where('uuid', $uuid)->first();

        if (! $source) {
            return;
        }

        $source->update([
            'is_active' => false,
            'tombstoned_at' => now(),
            'synced_at' => now(),
        ]);
        $this->deactivateManagedGameIfUnplayable($source);
        $meta['deleted_games']++;
    }

    /**
     * @param  array<string, int>  $meta
     */
    public function deactivateMissingFromFullSnapshot(int $runId, array &$meta): void
    {
        GamingDbxStudio::query()
            ->where('is_active', true)
            ->where(function ($query) use ($runId): void {
                $query->whereNull('last_seen_run_id')->orWhere('last_seen_run_id', '!=', $runId);
            })
            ->chunkById(250, function ($studios) use (&$meta): void {
                foreach ($studios as $studio) {
                    $studio->update([
                        'is_active' => false,
                        'tombstoned_at' => now(),
                    ]);
                    $meta['deleted_studios']++;
                }
            });

        GamingDbxGame::query()
            ->where('is_active', true)
            ->where(function ($query) use ($runId): void {
                $query->whereNull('last_seen_run_id')->orWhere('last_seen_run_id', '!=', $runId);
            })
            ->chunkById(250, function ($games) use (&$meta): void {
                foreach ($games as $source) {
                    $source->update([
                        'is_active' => false,
                        'tombstoned_at' => now(),
                    ]);
                    $this->deactivateManagedGameIfUnplayable($source);
                    $meta['deleted_games']++;
                }
            });
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function fillEmptyPublisherMetadata(Publisher $publisher, array $item): void
    {
        $values = [
            'image_url' => $this->nullableString($item['logo_url'] ?? null),
            'about' => $this->nullableString($item['about'] ?? null),
            'website_url' => $this->nullableString($item['website_url'] ?? null),
            'logo_background_color' => $this->nullableString($item['logo_background_color'] ?? null),
            'social_links' => is_array($item['social_links'] ?? null) ? $item['social_links'] : null,
        ];

        foreach ($values as $field => $value) {
            if (($publisher->{$field} === null || $publisher->{$field} === '') && $value !== null) {
                $publisher->{$field} = $value;
            }
        }

        if ($publisher->isDirty()) {
            $publisher->save();
        }
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function fillGameMetadata(Game $game, array $item, bool $managed): void
    {
        $values = [
            'description' => $this->nullableString($item['description'] ?? null),
            'game_type' => $this->nullableString($item['game_type'] ?? null),
        ];

        foreach ($values as $field => $value) {
            if ($value !== null && ($managed || $game->{$field} === null || $game->{$field} === '')) {
                $game->{$field} = $value;
            }
        }

        if ($managed) {
            $game->name = trim((string) ($item['name'] ?? $game->name));
            $game->is_active = true;
        }

        if ($game->isDirty()) {
            $game->save();
        }
    }

    /**
     * @param  array<string, int>  $meta
     */
    private function resolveCategory(?string $gameType, array &$meta): ?Category
    {
        $name = match ($gameType) {
            'slot' => 'Slot',
            'casino' => 'Casino',
            'instant-win' => 'Instant Win',
            'live-casino' => 'Live Casino',
            default => null,
        };

        if ($name === null) {
            return null;
        }

        $category = Category::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();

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
            $category = Category::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();

            if (! $category) {
                throw $exception;
            }
        }

        $meta['created_categories']++;

        return $category;
    }

    private function deactivateManagedGameIfUnplayable(GamingDbxGame $source): void
    {
        if (! $source->is_game_managed || ! $source->game_id) {
            return;
        }

        $hasActiveLauncher = SlotegratorGame::query()
            ->where('game_id', $source->game_id)
            ->where('is_active', true)
            ->exists();

        if (! $hasActiveLauncher) {
            Game::query()->whereKey($source->game_id)->update(['is_active' => false]);
        }
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function requiredUuid(array $item, string $resource): string
    {
        $uuid = trim((string) ($item['uuid'] ?? ''));

        if (! Str::isUuid($uuid)) {
            throw new RuntimeException("GamingDBX {$resource} contains an invalid UUID.");
        }

        return $uuid;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<int, array{url: string, width: mixed, height: mixed}>
     */
    private function imageVariants(array $item): array
    {
        $variants = [];

        foreach (is_array($item['vertical_image_variants'] ?? null) ? $item['vertical_image_variants'] : [] as $variant) {
            if (! is_array($variant)) {
                continue;
            }

            $url = $this->nullableString($variant['url'] ?? null);

            if ($url === null || ! filter_var($url, FILTER_VALIDATE_URL)) {
                continue;
            }

            $variants[$url] = [
                'url' => $url,
                'width' => $variant['width'] ?? null,
                'height' => $variant['height'] ?? null,
            ];
        }

        $verticalUrl = $this->nullableString($item['vertical_image_url'] ?? null);

        if ($verticalUrl !== null && filter_var($verticalUrl, FILTER_VALIDATE_URL) && ! isset($variants[$verticalUrl])) {
            $variants[$verticalUrl] = [
                'url' => $verticalUrl,
                'width' => null,
                'height' => null,
            ];
        }

        return array_values($variants);
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function payloadHash(array $payload): string
    {
        return hash('sha256', json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '');
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function buildUniqueSlug(string $modelClass, string $source): string
    {
        $base = Str::slug($source);
        $base = $base !== '' ? $base : 'item';
        $candidate = $base;
        $suffix = 2;

        while ($modelClass::query()->where('slug', $candidate)->exists()) {
            $candidate = $base.'-'.$suffix;
            $suffix++;
        }

        return $candidate;
    }
}
