<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Transaction */
class PlayerTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $precision = (int) ($this->currency?->precision ?? 0);
        $divisor = 10 ** $precision;

        return [
            'id' => $this->id,
            'amount_major' => round(((int) $this->amount) / $divisor, $precision),
            'currency_code' => $this->currency?->code,
            'created_at' => $this->created_at?->toISOString(),
            'status' => $this->status,
            'withdrawal_status' => $this->withdrawalRequest?->status,
            'approval_required' => $this->withdrawalRequest?->requires_manual_approval,
            'transaction_scope' => $this->transaction_scope,
            'type' => $this->type,
        ];
    }
}