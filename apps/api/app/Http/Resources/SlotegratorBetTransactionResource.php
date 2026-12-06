<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\SlotegratorTransaction */
class SlotegratorBetTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'provider_transaction_id' => $this->provider_transaction_id,
            'bet_transaction_id' => $this->bet_transaction_id,
            'transaction_type' => $this->transaction_type,
            'status' => $this->status,
            'amount_minor' => $this->amount_minor,
            'raw_amount' => $this->raw_amount,
            'player_id' => $this->player_id,
            'currency_code' => $this->currency_code,
            'game_uuid' => $this->game_uuid,
            'session_id' => $this->session_id,
            'round_id' => $this->round_id,
            'processed_at' => $this->processed_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
