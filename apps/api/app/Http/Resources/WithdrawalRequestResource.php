<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\WithdrawalRequest */
class WithdrawalRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isPlayerRequest = $request->user()?->role === 'player';

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'wallet_id' => $this->wallet_id,
            'currency_id' => $this->currency_id,
            'provider_id' => $this->when(! $isPlayerRequest, $this->provider_id),
            'provider_currency_route_id' => $this->provider_currency_route_id,
            'transaction_id' => $this->transaction_id,
            'payment_id' => $this->payment_id,
            'status' => $this->status,
            'amount_minor' => (int) $this->amount_minor,
            'idempotency_key' => $this->idempotency_key,
            'requires_manual_approval' => (bool) $this->requires_manual_approval,
            'requested_to' => $this->requested_to,
            'requested_comment' => $this->requested_comment,
            'approved_by' => $this->approved_by,
            'approved_at' => $this->approved_at?->toISOString(),
            'rejected_by' => $this->rejected_by,
            'rejected_at' => $this->rejected_at?->toISOString(),
            'rejection_reason' => $this->rejection_reason,
            'processed_at' => $this->processed_at?->toISOString(),
            'meta' => $this->when(! $isPlayerRequest, $this->meta),
            'user' => $this->whenLoaded('user', fn (): ?array => $this->user ? [
                'id' => $this->user->id,
                'email' => $this->user->email,
            ] : null),
            'wallet' => $this->whenLoaded('wallet', fn (): ?array => $this->wallet ? [
                'id' => $this->wallet->id,
                'type' => $this->wallet->type,
                'balance_minor' => (int) $this->wallet->balance_minor,
            ] : null),
            'currency' => $this->whenLoaded('currency', fn (): ?array => $this->currency ? [
                'id' => $this->currency->id,
                'code' => $this->currency->code,
                'name' => $this->currency->name,
                'symbol' => $this->currency->symbol,
            ] : null),
            'payment_method' => $this->when($isPlayerRequest && $this->relationLoaded('provider'), fn (): ?array => $this->provider ? [
                'display_name' => $this->provider->display_name ?: 'Payment method',
                'display_icon' => $this->provider->display_icon,
            ] : null),
            'provider' => $this->when(! $isPlayerRequest && $this->relationLoaded('provider'), fn (): ?array => $this->provider ? [
                'id' => $this->provider->id,
                'name' => $this->provider->name,
                'slug' => $this->provider->slug,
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
