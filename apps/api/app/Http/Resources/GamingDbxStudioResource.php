<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\GamingDbxStudio */
class GamingDbxStudioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'publisher_id' => $this->publisher_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'about' => $this->about,
            'website_url' => $this->website_url,
            'logo_url' => $this->logo_url,
            'logo_background_color' => $this->logo_background_color,
            'social_links' => $this->social_links,
            'is_active' => $this->is_active,
            'source_updated_at' => $this->source_updated_at,
            'synced_at' => $this->synced_at,
        ];
    }
}
