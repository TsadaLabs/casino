<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\LedgerEntry */
class LedgerEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'wallet_id' => $this->wallet_id,
            'transaction_id' => $this->transaction_id,
            'user_bonus_id' => $this->user_bonus_id,
            'direction' => $this->direction,
            'entry_type' => $this->entry_type,
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id,
            'amount_minor' => $this->amount_minor,
            'balance_before_minor' => $this->balance_before_minor,
            'balance_after_minor' => $this->balance_after_minor,
            'currency_id' => $this->currency_id,
            'meta' => $this->meta,
            'currency' => $this->whenLoaded('currency', function (): ?array {
                if ($this->currency === null) {
                    return null;
                }

                return [
                    'id' => $this->currency->id,
                    'code' => $this->currency->code,
                    'name' => $this->currency->name,
                    'symbol' => $this->currency->symbol,
                    'precision' => $this->currency->precision,
                ];
            }),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
