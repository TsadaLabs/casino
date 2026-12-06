<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ProviderCurrencyRoute */
class ProviderCurrencyRouteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'provider_id' => $this->provider_id,
            'provider' => $this->whenLoaded('provider', fn (): array => [
                'id' => $this->provider->id,
                'name' => $this->provider->name,
                'slug' => $this->provider->slug,
                'type' => $this->provider->type,
            ]),
            'currency_id' => $this->currency_id,
            'provider_currency_code' => $this->provider_currency_code,
            'cpay_currency_id' => $this->cpay_currency_id,
            'network_code' => $this->network_code,
            'network_label' => $this->network_label,
            'direction' => $this->direction,
            'is_active' => $this->is_active,
            'meta' => $this->meta,
            'currency' => new CurrencyResource($this->whenLoaded('currency')),
            'cpay_currency' => $this->whenLoaded('cpayCurrency', fn (): ?array => $this->cpayCurrency ? [
                'cpay_currency_id' => $this->cpayCurrency->cpay_currency_id,
                'name' => $this->cpayCurrency->name,
                'title' => $this->cpayCurrency->title,
                'node_type' => $this->cpayCurrency->node_type,
                'currency_type' => $this->cpayCurrency->currency_type,
            ] : null),
        ];
    }
}
