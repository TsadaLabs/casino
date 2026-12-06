<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Transaction */
class TransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'wallet_id' => $this->wallet_id,
            'currency_id' => $this->currency_id,
            'transaction_scope' => $this->transaction_scope,
            'type' => $this->type,
            'status' => $this->status,
            'amount' => $this->amount,
            'idempotency_key' => $this->idempotency_key,
            'meta' => $this->meta,
            'user' => $this->whenLoaded('user', function (): ?array {
                if ($this->user === null) {
                    return null;
                }

                return [
                    'id' => $this->user->id,
                    'email' => $this->user->email,
                ];
            }),
            'wallet' => $this->whenLoaded('wallet', function (): ?array {
                if ($this->wallet === null) {
                    return null;
                }

                return [
                    'id' => $this->wallet->id,
                    'user_id' => $this->wallet->user_id,
                    'currency_id' => $this->wallet->currency_id,
                    'type' => $this->wallet->type,
                    'balance_minor' => (int) $this->wallet->balance_minor,
                ];
            }),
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
            'ledger_entry' => $this->whenLoaded('ledgerEntry', function (): ?array {
                if ($this->ledgerEntry === null) {
                    return null;
                }

                return [
                    'id' => $this->ledgerEntry->id,
                    'wallet_id' => $this->ledgerEntry->wallet_id,
                    'transaction_id' => $this->ledgerEntry->transaction_id,
                    'direction' => $this->ledgerEntry->direction,
                    'amount_minor' => $this->ledgerEntry->amount_minor,
                    'balance_before_minor' => $this->ledgerEntry->balance_before_minor,
                    'balance_after_minor' => $this->ledgerEntry->balance_after_minor,
                    'currency_id' => $this->ledgerEntry->currency_id,
                    'meta' => $this->ledgerEntry->meta,
                    'created_at' => $this->ledgerEntry->created_at?->toISOString(),
                    'updated_at' => $this->ledgerEntry->updated_at?->toISOString(),
                ];
            }),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
