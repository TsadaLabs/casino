<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\UserBonus */
class UserBonusResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'bonus_id' => $this->bonus_id,
            'currency_id' => $this->currency_id,
            'status' => $this->status,
            'is_claimable' => (bool) $this->is_claimable,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'bonus_amount_minor' => (int) $this->bonus_amount_minor,
            'bonus_balance_minor' => (int) $this->bonus_balance_minor,
            'locked_winnings_minor' => (int) $this->locked_winnings_minor,
            'wagering_multiplier' => $this->wagering_multiplier,
            'wagering_required_minor' => (int) $this->wagering_required_minor,
            'wagering_completed_minor' => (int) $this->wagering_completed_minor,
            'activated_at' => $this->activated_at?->toISOString(),
            'expires_at' => $this->expires_at?->toISOString(),
            'completed_at' => $this->completed_at?->toISOString(),
            'cancelled_at' => $this->cancelled_at?->toISOString(),
            'cancel_reason' => $this->cancel_reason,
            'snapshot_json' => $this->snapshot_json,
            'meta' => $this->meta,
            'bonus' => $this->whenLoaded('bonus', fn (): array => [
                'id' => $this->bonus->id,
                'code' => $this->bonus->code,
                'name' => $this->bonus->name,
                'type' => $this->bonus->type,
            ]),
            'currency' => $this->whenLoaded('currency', fn (): array => [
                'id' => $this->currency->id,
                'code' => $this->currency->code,
                'name' => $this->currency->name,
                'symbol' => $this->currency->symbol,
            ]),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
