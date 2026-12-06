<?php

namespace App\Services\PaymentProviders;

use App\Models\WithdrawalRequest;
use App\Services\CpayApiClient;
use Illuminate\Support\Arr;
use RuntimeException;

class CpayWithdrawalHandler implements WithdrawalProviderHandler
{
    public function __construct(
        private readonly CpayApiClient $cpayApiClient,
    ) {}

    public function execute(WithdrawalRequest $withdrawalRequest): array
    {
        $providerConfig = is_array($withdrawalRequest->provider?->config) ? $withdrawalRequest->provider->config : [];
        $cpayConfig = Arr::get($providerConfig, 'cpay');

        if (! is_array($cpayConfig)) {
            throw new RuntimeException('CPAY provider config is not configured.');
        }

        $toAddress = trim((string) $withdrawalRequest->requested_to);

        if ($toAddress === '') {
            throw new RuntimeException('CPAY withdrawal wallet address is not set.');
        }

        $currencyToken = trim((string) ($withdrawalRequest->providerCurrencyRoute?->cpay_currency_id ?? ''));

        if ($currencyToken === '') {
            throw new RuntimeException('CPAY currency token is not configured for selected route.');
        }

        $token = (string) ($this->cpayApiClient->authenticateAccount($cpayConfig)['token'] ?? '');

        if ($token === '') {
            throw new RuntimeException('Failed to resolve CPAY auth token.');
        }

        $amount = $this->minorToMajor(
            amountMinor: (int) $withdrawalRequest->amount_minor,
            precision: (int) ($withdrawalRequest->currency?->precision ?? 0),
        );

        $payload = [
            'to' => $toAddress,
            'amount' => $amount,
            'currencyToken' => $currencyToken,
        ];

        $comment = trim((string) $withdrawalRequest->requested_comment);
        if ($comment !== '') {
            $payload['comment'] = $comment;
        }

        $password = trim((string) Arr::get($cpayConfig, 'withdrawal_password', ''));
        if ($password !== '') {
            $payload['password'] = $password;
        }

        $sign = trim((string) Arr::get($cpayConfig, 'withdrawal_sign', ''));
        if ($sign !== '') {
            $payload['sign'] = $sign;
        }

        $response = $this->cpayApiClient->withdrawFromWallet(
            providerConfig: $cpayConfig,
            token: $token,
            idempotencyKey: (string) $withdrawalRequest->idempotency_key,
            payload: $payload,
        );

        $providerPaymentId = trim((string) Arr::get($response, 'data.id', ''));

        return [
            'status' => WithdrawalRequest::STATUS_PROCESSING,
            'provider_payment_id' => $providerPaymentId !== '' ? $providerPaymentId : null,
            'provider_transaction_id' => $providerPaymentId !== '' ? $providerPaymentId : null,
            'request_payload' => $payload,
            'response_payload' => $response,
        ];
    }

    private function minorToMajor(int $amountMinor, int $precision): string
    {
        if ($precision <= 0) {
            return (string) $amountMinor;
        }

        $divisor = 10 ** $precision;
        $whole = intdiv($amountMinor, $divisor);
        $fraction = $amountMinor % $divisor;

        return sprintf('%d.%s', $whole, str_pad((string) $fraction, $precision, '0', STR_PAD_LEFT));
    }
}
