<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\WalletAddress */
class WalletAddressResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'wallet_id' => $this->wallet_id,
            'provider_currency_route_id' => $this->provider_currency_route_id,
            'address' => $this->address,
            'tag' => $this->tag,
            'memo' => $this->memo,
            'status' => $this->status,
            'is_default' => $this->is_default,
            'expires_at' => $this->expires_at,
            'last_used_at' => $this->last_used_at,
            'provider_currency_route' => $this->providerCurrencyRoute ? [
                'id' => $this->providerCurrencyRoute->id,
                'provider_currency_code' => $this->providerCurrencyRoute->provider_currency_code,
                'network_code' => $this->providerCurrencyRoute->network_code,
                'network_label' => $this->providerCurrencyRoute->network_label,
                'direction' => $this->providerCurrencyRoute->direction,
            ] : null,
        ];
    }
}
