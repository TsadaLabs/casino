<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class PlayerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'phone' => $this->phone,
            'phone_verified_at' => $this->phone_verified_at?->toISOString(),
            'terms_accepted_at' => $this->terms_accepted_at?->toISOString(),
            'username' => $this->username,
            'role' => $this->role,
            'selected_wallet_id' => $this->selected_wallet_id,
            'country' => $this->whenLoaded('country', fn (): array => [
                'id' => $this->country->id,
                'code' => $this->country->code,
                'name' => $this->country->name,
            ]),
            'tags' => $this->whenLoaded('tags', fn (): array => $this->tags
                ->map(fn ($tag): array => [
                    'id' => $tag->id,
                    'code' => $tag->code,
                    'name' => $tag->name,
                ])
                ->values()
                ->all()),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
