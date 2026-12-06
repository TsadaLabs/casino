<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\SlotegratorGame */
class SlotegratorGameResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'game_id' => $this->game_id,
            'game_name' => $this->game?->name,
            'uuid' => $this->uuid,
            'name' => $this->name,
            'image' => $this->image,
            'type' => $this->type,
            'provider' => $this->provider,
            'technology' => $this->technology,
            'has_lobby' => $this->has_lobby,
            'is_mobile' => $this->is_mobile,
            'has_freespins' => $this->has_freespins,
            'has_tables' => $this->has_tables,
            'freespin_valid_until_full_day' => $this->freespin_valid_until_full_day,
            'label' => $this->label,
            'parameters' => $this->parameters,
            'is_active' => $this->is_active,
            'synced_at' => $this->synced_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
