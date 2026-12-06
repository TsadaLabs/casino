<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Language */
class LanguageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'native_name' => $this->native_name,
            'locale' => $this->locale,
            'is_default' => $this->is_default,
            'is_enabled' => $this->is_enabled,
            'sort_order' => $this->sort_order,
        ];
    }
}
