<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Game */
class GameResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'publisher_id' => $this->publisher_id,
            'name' => $this->name,
            'slug' => $this->slug,
            // Temporary compatibility alias while clients migrate to images[].variants[].
            'image_url' => $this->primaryImageUrl(),
            'images' => ImageResource::collection($this->whenLoaded('images')),
            'description' => $this->description,
            'game_type' => $this->game_type,
            'is_active' => $this->is_active,
            'category_ids' => $this->whenLoaded('categories', fn (): array => $this->categories->pluck('id')->map(fn ($id) => (int) $id)->values()->all()),
            'currency_ids' => $this->whenLoaded('currencies', fn (): array => $this->currencies->pluck('id')->map(fn ($id) => (int) $id)->values()->all()),
            'publisher' => new PublisherResource($this->whenLoaded('publisher')),
            'categories' => CategoryResource::collection($this->whenLoaded('categories')),
            'currencies' => CurrencyResource::collection($this->whenLoaded('currencies')),
        ];
    }
}
