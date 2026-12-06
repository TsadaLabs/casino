<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Publisher */
class PublisherResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'image_url' => $this->image_url,
            'about' => $this->about,
            'website_url' => $this->website_url,
            'logo_background_color' => $this->logo_background_color,
            'social_links' => $this->social_links,
            'games_count' => $this->whenCounted('games'),
        ];
    }
}
