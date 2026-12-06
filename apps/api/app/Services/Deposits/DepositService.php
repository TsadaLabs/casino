<?php

namespace App\Services\Deposits;

use App\Models\Currency;
use App\Models\DepositRequest;
use App\Models\Payment;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use App\Models\Transaction;
use App\Services\LedgerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DepositService
{
    public function __construct(
        private readonly LedgerService $ledgerService,
    ) {}

    public function create(
        int $userId,
        int $currencyId,
        string $walletType,
        mixed $rawAmount,
        string $idempotencyKey,
        array $meta,
    ): array {
        $currency = Currency::query()
            ->select(['id', 'precision'])
            ->findOrFail($currencyId);

        $amountMajor = $this->normalizeMajorAmount($rawAmount, (int) $currency->precision);
        $amountMinor = $this->amountToMinor($amountMajor, (int) $currency->precision);

        $result = $this->createDepositRequest(
            userId: $userId,
            currencyId: $currencyId,
            walletType: $walletType,
            amountMajor: $amountMajor,
            amountMinor: $amountMinor,
            idempotencyKey: $idempotencyKey,
            meta: $meta,
        );

        return array_merge($result, [
            'wallet_type' => $walletType,
            'currency_precision' => (int) $currency->precision,
        ]);
    }

    private function createDepositRequest(
        int $userId,
        int $currencyId,
        string $walletType,
        string $amountMajor,
        int $amountMinor,
        string $idempotencyKey,
        array $meta,
    ): array {
        $providerRouteId = (int) ($meta['provider_currency_route_id'] ?? 0);

        $route = ProviderCurrencyRoute::query()
            ->with('provider')
            ->whereKey($providerRouteId)
            ->where('currency_id', $currencyId)
            ->where('is_active', true)
            ->first();

        if ($route === null) {
            throw ValidationException::withMessages([
                'meta.provider_currency_route_id' => ['The selected provider route is invalid.'],
            ]);
        }

        if (! in_array($route->direction, [ProviderCurrencyRoute::DIRECTION_DEPOSIT, ProviderCurrencyRoute::DIRECTION_BOTH], true)) {
            throw ValidationException::withMessages([
                'meta.provider_currency_route_id' => ['The selected provider route does not support deposits.'],
            ]);
        }

        $provider = $route->provider;

        if ($provider === null || $provider->type !== Provider::TYPE_PAYMENT || ! $provider->is_active) {
            throw ValidationException::withMessages([
                'meta.provider_currency_route_id' => ['The selected provider is not available for deposits.'],
            ]);
        }

        $requestedProvider = strtolower(trim((string) ($meta['provider'] ?? '')));

        if ($requestedProvider !== '' && $requestedProvider !== strtolower((string) $provider->slug)) {
            throw ValidationException::withMessages([
                'meta.provider' => ['Provider does not match selected route.'],
            ]);
        }

        if ($provider->slug !== 'dummy') {
            throw ValidationException::withMessages([
                'meta.provider_currency_route_id' => ['This payment method does not support player-created deposit requests.'],
            ]);
        }

        return DB::transaction(function () use (
            $userId,
            $currencyId,
            $walletType,
            $amountMajor,
            $amountMinor,
            $idempotencyKey,
            $meta,
            $provider,
            $route,
        ): array {
            $result = $this->ledgerService->deposit(
                userId: $userId,
                currencyId: $currencyId,
                walletType: $walletType,
                amountMinor: $amountMinor,
                idempotencyKey: $idempotencyKey,
                meta: $meta,
                transactionScope: Transaction::SCOPE_CASH,
            );

            $transaction = $result['transaction'];

            $payment = Payment::query()->firstOrCreate(
                [
                    'provider_id' => $provider->id,
                    'type' => Payment::TYPE_DEPOSIT,
                    'idempotency_key' => $idempotencyKey,
                ],
                [
                    'wallet_id' => $transaction->wallet_id,
                    'user_id' => $userId,
                    'currency_id' => $currencyId,
                    'provider_currency_route_id' => $route->id,
                    'status' => Payment::STATUS_CONFIRMED,
                    'amount' => $amountMajor,
                    'amount_minor' => $amountMinor,
                    'requested_network_code' => (string) $route->network_code,
                    'confirmed_at' => now(),
                    'meta' => [
                        'provider' => $provider->slug,
                        'request_type' => 'deposit_request',
                    ],
                ],
            );

            $depositRequest = DepositRequest::query()->firstOrCreate(
                [
                    'payment_id' => $payment->id,
                ],
                [
                    'user_id' => $userId,
                    'wallet_id' => $transaction->wallet_id,
                    'currency_id' => $currencyId,
                    'provider_id' => $provider->id,
                    'provider_currency_route_id' => $route->id,
                    'transaction_id' => $transaction->id,
                    'status' => DepositRequest::STATUS_CONFIRMED,
                    'amount_minor' => $amountMinor,
                    'idempotency_key' => $idempotencyKey,
                    'requested_from' => trim((string) ($meta['from'] ?? '')) ?: null,
                    'requested_comment' => trim((string) ($meta['comment'] ?? '')) ?: null,
                    'processed_at' => now(),
                    'meta' => [
                        'provider' => $provider->slug,
                    ],
                ],
            );

            return array_merge($result, [
                'deposit_request' => $depositRequest,
                'payment' => $payment,
            ]);
        });
    }

    private function normalizeMajorAmount(mixed $rawAmount, int $precision): string
    {
        $amount = is_string($rawAmount) ? trim($rawAmount) : (string) $rawAmount;

        if (! preg_match('/^\d+(?:\.\d+)?$/', $amount)) {
            throw ValidationException::withMessages([
                'amount' => ['The amount field must be a valid positive decimal number.'],
            ]);
        }

        if (str_contains($amount, '.')) {
            [$whole, $fraction] = explode('.', $amount, 2);
        } else {
            $whole = $amount;
            $fraction = '';
        }

        if (strlen($fraction) > $precision) {
            throw ValidationException::withMessages([
                'amount' => [sprintf('The amount field must not have more than %d decimal places.', $precision)],
            ]);
        }

        $normalized = $precision === 0
            ? $whole
            : $whole.'.'.str_pad($fraction, $precision, '0');

        return rtrim(rtrim($normalized, '0'), '.');
    }

    private function amountToMinor(string $amount, int $precision): int
    {
        if (str_contains($amount, '.')) {
            [$whole, $fraction] = explode('.', $amount, 2);
        } else {
            $whole = $amount;
            $fraction = '';
        }

        $fraction = str_pad($fraction, $precision, '0');
        $amountMinor = ((int) $whole * (10 ** $precision)) + (int) $fraction;

        if ($amountMinor < 1) {
            throw ValidationException::withMessages([
                'amount' => ['The amount field must be greater than 0.'],
            ]);
        }

        return $amountMinor;
    }
}
