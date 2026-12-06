<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Category */
class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'image_url' => $this->image_url,
            'sort_order' => (int) ($this->sort_order ?? 0),
            'games_count' => $this->whenCounted('games'),
            'games' => GameResource::collection($this->whenLoaded('games')),
        ];
    }
}
