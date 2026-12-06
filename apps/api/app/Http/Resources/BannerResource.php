<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Banner */
class BannerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'cta_label' => $this->cta_label,
            'image_url' => $this->image_url,
            'mobile_image_url' => $this->mobile_image_url,
            'link_type' => $this->link_type,
            'link_target' => $this->link_target,
            'bonus_id' => $this->bonus_id,
            'bonus' => $this->whenLoaded('bonus', function (): ?array {
                if ($this->bonus === null) {
                    return null;
                }

                return [
                    'id' => $this->bonus->id,
                    'code' => $this->bonus->code,
                    'name' => $this->bonus->name,
                    'status' => $this->bonus->status,
                ];
            }),
            'status' => $this->status,
            'starts_at' => $this->starts_at?->toISOString(),
            'ends_at' => $this->ends_at?->toISOString(),
            'audience' => $this->audience,
            'metadata' => $this->metadata,
            'placements' => $this->whenLoaded('placementItems', function (): array {
                return $this->placementItems->map(fn ($item): array => [
                    'id' => $item->id,
                    'placement_id' => $item->placement_id,
                    'placement_key' => $item->placement?->key,
                    'placement_label' => $item->placement?->label,
                    'sort_order' => $item->sort_order,
                    'is_active' => (bool) $item->is_active,
                    'starts_at' => $item->starts_at?->toISOString(),
                    'ends_at' => $item->ends_at?->toISOString(),
                ])->all();
            }),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
