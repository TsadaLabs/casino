<?php

namespace App\Services\Banners;

use App\Models\Banner;
use App\Models\BannerPlacement;
use App\Support\Banners\BannerAudience;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PublicBannerService
{
    /**
     * @return Collection<int, Banner>
     */
    public function bannersForPlacement(BannerPlacement $placement, string $audience = BannerAudience::GUESTS): Collection
    {
        if (! $placement->is_active) {
            return collect();
        }

        $audience = in_array($audience, BannerAudience::all(), true)
            ? $audience
            : BannerAudience::GUESTS;

        $query = Banner::query()
            ->with('bonus:id,code,name,status')
            ->select('banners.*')
            ->join('banner_placement_items', 'banner_placement_items.banner_id', '=', 'banners.id')
            ->where('banner_placement_items.placement_id', $placement->id)
            ->where('banner_placement_items.is_active', true)
            ->where(function (Builder $query): void {
                $query->whereNull('banner_placement_items.starts_at')
                    ->orWhere('banner_placement_items.starts_at', '<=', now());
            })
            ->where(function (Builder $query): void {
                $query->whereNull('banner_placement_items.ends_at')
                    ->orWhere('banner_placement_items.ends_at', '>=', now());
            })
            ->activeForDisplay()
            ->forAudience($audience)
            ->orderBy('banner_placement_items.sort_order')
            ->orderBy('banner_placement_items.id');

        if ($placement->max_items !== null && $placement->max_items > 0) {
            $query->limit($placement->max_items);
        }

        return $query->get();
    }

    /**
     * @return Collection<int, BannerPlacement>
     */
    public function bootstrapPlacements(): Collection
    {
        return BannerPlacement::query()
            ->where('is_active', true)
            ->where('include_in_bootstrap', true)
            ->orderBy('id')
            ->get();
    }
}
