<?php

namespace App\Services;

use App\Models\Game;
use App\Models\Image;
use Illuminate\Support\Facades\DB;

class GameImageService
{
    /**
     * @param  array<int, array{url: mixed, width?: mixed, height?: mixed}>  $variants
     */
    public function syncVariants(Game $game, array $variants, bool $makePrimary = false): ?Image
    {
        $variants = $this->normalizeVariants($variants);

        if ($variants === []) {
            return null;
        }

        return DB::transaction(function () use ($game, $variants, $makePrimary): Image {
            Game::query()->whereKey($game->id)->lockForUpdate()->first();

            $urls = array_column($variants, 'url');
            $image = $game->images()
                ->whereHas('variants', fn ($query) => $query->whereIn('url', $urls))
                ->with('variants')
                ->first();

            $image ??= $game->images()->create(['is_primary' => false]);

            foreach ($variants as $variant) {
                $image->variants()->updateOrCreate(
                    ['url' => $variant['url']],
                    [
                        'width' => $variant['width'],
                        'height' => $variant['height'],
                    ],
                );
            }

            $hasPrimary = $game->images()->where('is_primary', true)->exists();

            if ($makePrimary || ! $hasPrimary) {
                $this->markPrimaryWithinTransaction($game, $image);
            }

            return $image->refresh()->load('variants');
        });
    }

    public function setPrimaryUrl(Game $game, ?string $url): ?Image
    {
        $url = trim((string) $url);

        if ($url === '') {
            DB::transaction(function () use ($game): void {
                Game::query()->whereKey($game->id)->lockForUpdate()->first();
                $game->images()->update(['is_primary' => false]);
            });

            return null;
        }

        return $this->syncVariants($game, [['url' => $url]], true);
    }

    public function markPrimary(Game $game, Image $image): void
    {
        DB::transaction(function () use ($game, $image): void {
            Game::query()->whereKey($game->id)->lockForUpdate()->first();
            $this->markPrimaryWithinTransaction($game, $image);
        });
    }

    private function markPrimaryWithinTransaction(Game $game, Image $image): void
    {
        $game->images()->where('id', '!=', $image->id)->update(['is_primary' => false]);
        $image->update(['is_primary' => true]);
    }

    /**
     * @param  array<int, array{url: mixed, width?: mixed, height?: mixed}>  $variants
     * @return array<int, array{url: string, width: int|null, height: int|null}>
     */
    private function normalizeVariants(array $variants): array
    {
        $normalized = [];

        foreach ($variants as $variant) {
            $url = is_string($variant['url'] ?? null) ? trim($variant['url']) : '';

            if ($url === '' || isset($normalized[$url])) {
                continue;
            }

            $normalized[$url] = [
                'url' => $url,
                'width' => is_numeric($variant['width'] ?? null) ? max(1, (int) $variant['width']) : null,
                'height' => is_numeric($variant['height'] ?? null) ? max(1, (int) $variant['height']) : null,
            ];
        }

        return array_values($normalized);
    }
}
