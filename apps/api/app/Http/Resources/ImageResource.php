<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Image */
class ImageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'is_primary' => $this->is_primary,
            'variants' => ImageVariantResource::collection($this->whenLoaded('variants')),
        ];
    }
}
