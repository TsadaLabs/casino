<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\CasinoRank */
class CasinoRankResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'threshold_xp' => (int) $this->threshold_xp,
            'sort_order' => (int) $this->sort_order,
            'is_active' => (bool) $this->is_active,
            'benefits' => $this->benefits,
            'avatar_path' => $this->avatar_path,
            'avatar_url' => $this->avatarUrl(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    private function avatarUrl(): ?string
    {
        if (! is_string($this->avatar_path) || trim($this->avatar_path) === '') {
            return null;
        }

        return rtrim((string) config('app.frontend_app_url'), '/')
            .'/'.ltrim($this->avatar_path, '/');
    }
}
