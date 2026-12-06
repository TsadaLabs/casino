<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\GamingDbxGame */
class GamingDbxGameResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'studio_uuid' => $this->studio_uuid,
            'game_id' => $this->game_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'public_slug' => $this->public_slug,
            'description' => $this->description,
            'game_type' => $this->game_type,
            'image_url' => $this->image_url,
            'vertical_image_url' => $this->vertical_image_url,
            'vertical_image_variants' => $this->vertical_image_variants,
            'is_active' => $this->is_active,
            'source_updated_at' => $this->source_updated_at,
            'synced_at' => $this->synced_at,
        ];
    }
}
