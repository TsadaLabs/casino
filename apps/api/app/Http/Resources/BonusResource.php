<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Bonus */
class BonusResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'type' => $this->type,
            'status' => $this->status,
            'currency_id' => $this->currency_id,
            'currency' => $this->whenLoaded('currency', function (): ?array {
                if ($this->currency === null) {
                    return null;
                }

                return [
                    'id' => $this->currency->id,
                    'code' => $this->currency->code,
                    'name' => $this->currency->name,
                    'symbol' => $this->currency->symbol,
                ];
            }),
            'amount_minor' => $this->amount_minor,
            'percentage' => $this->percentage !== null ? (float) $this->percentage : null,
            'max_bonus_amount_minor' => $this->max_bonus_amount_minor,
            'min_deposit_amount_minor' => $this->min_deposit_amount_minor,
            'wagering_multiplier' => $this->wagering_multiplier !== null ? (float) $this->wagering_multiplier : null,
            'validity_hours' => $this->validity_hours,
            'wallet_mode' => $this->wallet_mode,
            'bonus_mode' => $this->bonus_mode,
            'win_mode' => $this->win_mode,
            'completion_mode' => $this->completion_mode,
            'is_claimable' => (bool) $this->is_claimable,
            'bonus_config_json' => $this->bonus_config_json,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'deleted_at' => $this->deleted_at?->toISOString(),
        ];
    }
}
