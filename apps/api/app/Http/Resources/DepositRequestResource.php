<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\DepositRequest */
class DepositRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $precision = (int) ($this->currency?->precision ?? 0);
        $divisor = 10 ** $precision;

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'wallet_id' => $this->wallet_id,
            'currency_id' => $this->currency_id,
            'provider_currency_route_id' => $this->provider_currency_route_id,
            'transaction_id' => $this->transaction_id,
            'payment_id' => $this->payment_id,
            'status' => $this->status,
            'amount_major' => round(((int) $this->amount_minor) / $divisor, $precision),
            'idempotency_key' => $this->idempotency_key,
            'requested_from' => $this->requested_from,
            'requested_comment' => $this->requested_comment,
            'processed_at' => $this->processed_at?->toISOString(),
            'currency' => $this->whenLoaded('currency', fn (): ?array => $this->currency ? [
                'id' => $this->currency->id,
                'code' => $this->currency->code,
                'name' => $this->currency->name,
                'symbol' => $this->currency->symbol,
                'precision' => (int) $this->currency->precision,
            ] : null),
            'payment_method' => $this->whenLoaded('provider', fn (): ?array => $this->provider ? [
                'display_name' => $this->provider->display_name ?: 'Payment method',
                'display_icon' => $this->provider->display_icon,
            ] : null),
            'payment' => $this->whenLoaded('payment', fn (): ?array => $this->payment ? [
                'id' => $this->payment->id,
                'status' => $this->payment->status,
                'provider_payment_id' => $this->payment->provider_payment_id,
                'provider_transaction_id' => $this->payment->provider_transaction_id,
            ] : null),
            'transaction' => $this->whenLoaded('transaction', fn (): ?array => $this->transaction ? [
                'id' => $this->transaction->id,
                'status' => $this->transaction->status,
                'type' => $this->transaction->type,
                'amount' => (int) $this->transaction->amount,
            ] : null),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
