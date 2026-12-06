<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Bet */
class AdminBetResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'provider_id' => $this->provider_id,
            'player_id' => $this->player_id,
            'currency_id' => $this->currency_id,
            'game_id' => $this->game_id,
            'session_id' => $this->session_id,
            'status' => $this->status,
            'is_closed' => (bool) $this->is_closed,
            'close_reason' => $this->close_reason,
            'bet_minor' => (int) $this->bet_minor,
            'payout_minor' => (int) $this->payout_minor,
            'has_final_flag' => (bool) $this->has_final_flag,
            'started_at' => $this->started_at?->toISOString(),
            'last_transaction_at' => $this->last_transaction_at?->toISOString(),
            'closed_at' => $this->closed_at?->toISOString(),
            'meta' => $this->meta,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
