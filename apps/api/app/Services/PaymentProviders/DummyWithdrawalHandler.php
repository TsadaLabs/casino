<?php

namespace App\Services\PaymentProviders;

use App\Models\WithdrawalRequest;
use RuntimeException;

class DummyWithdrawalHandler implements WithdrawalProviderHandler
{
    public function execute(WithdrawalRequest $withdrawalRequest): array
    {
        $providerConfig = is_array($withdrawalRequest->provider?->config) ? $withdrawalRequest->provider->config : [];
        $dummyConfig = is_array($providerConfig['dummy'] ?? null) ? $providerConfig['dummy'] : [];
        $autoConfirmWithdrawal = (bool) ($dummyConfig['auto_confirm_withdrawal'] ?? true);

        if (! $autoConfirmWithdrawal) {
            throw new RuntimeException('Dummy provider auto confirm withdrawal is disabled.');
        }

        $paymentId = 'dummy:withdrawal:'.$withdrawalRequest->id;

        return [
            'status' => WithdrawalRequest::STATUS_CONFIRMED,
            'provider_payment_id' => $paymentId,
            'provider_transaction_id' => $paymentId,
            'request_payload' => [
                'provider' => 'dummy',
                'idempotency_key' => $withdrawalRequest->idempotency_key,
                'amount_minor' => (int) $withdrawalRequest->amount_minor,
            ],
            'response_payload' => [
                'status' => 'ok',
                'id' => $paymentId,
            ],
        ];
    }
}
