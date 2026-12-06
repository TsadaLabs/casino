<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\CpayCurrency */
class CpayCurrencyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'provider_id' => $this->provider_id,
            'cpay_currency_id' => $this->cpay_currency_id,
            'name' => $this->name,
            'title' => $this->title,
            'node_type' => $this->node_type,
            'currency_type' => $this->currency_type,
            'main_currency_id' => $this->main_currency_id,
            'replenish_minimum_value' => $this->replenish_minimum_value,
            'decimals' => $this->decimals,
            'support_swap' => $this->support_swap,
            'support_multisend' => $this->support_multisend,
            'support_recurring_payment' => $this->support_recurring_payment,
            'is_in_checkout' => $this->is_in_checkout,
            'contract_address' => $this->contract_address,
            'last_synced_at' => $this->last_synced_at?->toISOString(),
        ];
    }
}
