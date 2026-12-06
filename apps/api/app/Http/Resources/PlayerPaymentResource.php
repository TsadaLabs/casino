<?php

namespace App\Http\Resources;

use App\Models\DepositRequest;
use App\Models\Payment;
use App\Models\WithdrawalRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Payment */
class PlayerPaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $precision = (int) ($this->currency?->precision ?? 0);
        $divisor = 10 ** $precision;
        $requestStatus = $this->requestStatus();

        return [
            'id' => $this->id,
            'type' => $this->type,
            'status' => $requestStatus ?? $this->status,
            'payment_status' => $this->status,
            'request_status' => $requestStatus,
            'amount_major' => round(((int) $this->amount_minor) / $divisor, $precision),
            'created_at' => $this->created_at?->toISOString(),
            'processed_at' => ($this->withdrawalRequest?->processed_at ?? $this->depositRequest?->processed_at ?? $this->confirmed_at ?? $this->failed_at)?->toISOString(),
            'provider_payment_id' => $this->provider_payment_id,
            'provider_transaction_id' => $this->provider_transaction_id,
            'tx_hash' => $this->tx_hash,
            'requested_to' => $this->withdrawalRequest?->requested_to ?? $this->to_address,
            'requested_from' => $this->depositRequest?->requested_from ?? $this->from_address,
            'requested_comment' => $this->withdrawalRequest?->requested_comment ?? $this->depositRequest?->requested_comment,
            'requires_manual_approval' => (bool) ($this->withdrawalRequest?->requires_manual_approval ?? false),
            'currency' => $this->whenLoaded('currency', fn (): ?array => $this->currency ? [
                'id' => $this->currency->id,
                'code' => $this->currency->code,
                'symbol' => $this->currency->symbol,
                'precision' => (int) $this->currency->precision,
            ] : null),
            'payment_method' => $this->whenLoaded('provider', fn (): ?array => $this->provider ? [
                'display_name' => $this->provider->display_name ?: 'Payment method',
                'display_icon' => $this->provider->display_icon,
            ] : null),
        ];
    }

    private function requestStatus(): ?string
    {
        if ($this->withdrawalRequest instanceof WithdrawalRequest) {
            return $this->withdrawalRequest->status;
        }

        if ($this->depositRequest instanceof DepositRequest) {
            return $this->depositRequest->status;
        }

        return null;
    }
}
