<?php

namespace App\Services\PaymentProviders;

use App\Models\WithdrawalRequest;

interface WithdrawalProviderHandler
{
    /**
     * @return array{status: string, provider_payment_id: ?string, provider_transaction_id: ?string, request_payload: array<string, mixed>|null, response_payload: array<string, mixed>|null}
     */
    public function execute(WithdrawalRequest $withdrawalRequest): array;
}
