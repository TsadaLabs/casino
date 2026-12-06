<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\BannerPlacementItem */
class BannerPlacementItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'banner_id' => $this->banner_id,
            'placement_id' => $this->placement_id,
            'sort_order' => $this->sort_order,
            'is_active' => (bool) $this->is_active,
            'starts_at' => $this->starts_at?->toISOString(),
            'ends_at' => $this->ends_at?->toISOString(),
            'banner' => $this->whenLoaded('banner', fn () => (new BannerResource($this->banner))->resolve($request)),
            'placement' => $this->whenLoaded('placement', fn () => (new BannerPlacementResource($this->placement))->resolve($request)),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
