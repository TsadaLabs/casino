<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Banner */
class PublicBannerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $locale = strtolower(trim((string) $request->query('locale', 'en')));

        return [
            'id' => $this->id,
            'title' => $this->resolveLocalizedValue($this->title ?? [], $locale),
            'subtitle' => $this->resolveLocalizedNullableValue($this->subtitle ?? [], $locale),
            'cta_label' => $this->resolveLocalizedNullableValue($this->cta_label ?? [], $locale),
            'image_url' => $this->image_url,
            'mobile_image_url' => $this->mobile_image_url,
            'link_type' => $this->link_type,
            'link_target' => $this->link_target,
            'bonus' => $this->whenLoaded('bonus', function (): ?array {
                if ($this->bonus === null) {
                    return null;
                }

                return [
                    'id' => $this->bonus->id,
                    'code' => $this->bonus->code,
                    'name' => $this->bonus->name,
                ];
            }),
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function resolveLocalizedValue(array $values, string $locale): string
    {
        return $this->resolveLocalizedNullableValue($values, $locale) ?? '';
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function resolveLocalizedNullableValue(array $values, string $locale): ?string
    {
        if (isset($values[$locale]) && is_string($values[$locale]) && trim($values[$locale]) !== '') {
            return trim($values[$locale]);
        }

        if (isset($values['en']) && is_string($values['en']) && trim($values['en']) !== '') {
            return trim($values['en']);
        }

        foreach ($values as $value) {
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }
}
