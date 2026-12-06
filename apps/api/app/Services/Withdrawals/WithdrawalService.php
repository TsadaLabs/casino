<?php

namespace App\Services\Withdrawals;

use App\Exceptions\LedgerOperationException;
use App\Jobs\ProcessWithdrawalRequestJob;
use App\Models\Payment;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use App\Services\LedgerService;
use App\Settings\WithdrawalSettings;
use App\Support\Events\EventRecorder;
use App\Support\Events\EventType;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WithdrawalService
{
    public function __construct(
        private readonly LedgerService $ledgerService,
        private readonly EventRecorder $eventRecorder,
    ) {}

    public function create(
        int $userId,
        int $walletId,
        mixed $rawAmount,
        string $idempotencyKey,
        array $meta,
    ): array {
        $wallet = Wallet::query()
            ->with('currency:id,precision')
            ->whereKey($walletId)
            ->where('user_id', $userId)
            ->where('type', Wallet::TYPE_FUNDS)
            ->first();

        if ($wallet === null || $wallet->currency === null) {
            throw LedgerOperationException::walletNotFound();
        }

        $currencyId = (int) $wallet->currency_id;

        $amountMinor = $this->amountToMinor(
            rawAmount: $rawAmount,
            precision: (int) $wallet->currency->precision,
        );

        $result = $this->createWithdrawalRequest(
            userId: $userId,
            walletId: $walletId,
            currencyId: $currencyId,
            amountMinor: $amountMinor,
            idempotencyKey: $idempotencyKey,
            meta: $meta,
        );

        $withdrawalRequest = $result['withdrawal_request'] ?? null;

        if ($withdrawalRequest instanceof WithdrawalRequest && ! ($result['idempotent_replay'] ?? false)) {
            $this->eventRecorder->record(EventType::WITHDRAWAL_REQUEST_CREATED, [
                'user_id' => $userId,
                'provider_name' => (string) ($withdrawalRequest->provider?->slug ?? $meta['provider'] ?? ''),
                'source' => 'withdrawal_service',
                'event_details' => [
                    'withdrawal_request_id' => $withdrawalRequest->id,
                    'payment_id' => $withdrawalRequest->payment_id,
                    'transaction_id' => $withdrawalRequest->transaction_id,
                    'status' => (string) $withdrawalRequest->status,
                    'approval_required' => (bool) ($result['approval_required'] ?? false),
                    'amount_minor' => (int) $withdrawalRequest->amount_minor,
                    'currency_id' => (int) $withdrawalRequest->currency_id,
                ],
            ]);
        }

        return array_merge($result, [
            'wallet_type' => Wallet::TYPE_FUNDS,
            'currency_precision' => (int) $wallet->currency->precision,
        ]);
    }

    private function createWithdrawalRequest(
        int $userId,
        int $walletId,
        int $currencyId,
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

        if (! in_array($route->direction, [ProviderCurrencyRoute::DIRECTION_WITHDRAW, ProviderCurrencyRoute::DIRECTION_BOTH], true)) {
            throw ValidationException::withMessages([
                'meta.provider_currency_route_id' => ['The selected provider route does not support withdrawals.'],
            ]);
        }

        $provider = $route->provider;

        if ($provider === null || $provider->type !== Provider::TYPE_PAYMENT || ! $provider->is_active) {
            throw ValidationException::withMessages([
                'meta.provider_currency_route_id' => ['The selected provider is not available for withdrawals.'],
            ]);
        }

        $requestedProvider = strtolower(trim((string) ($meta['provider'] ?? '')));

        if ($requestedProvider !== '' && $requestedProvider !== strtolower((string) $provider->slug)) {
            throw ValidationException::withMessages([
                'meta.provider' => ['Provider does not match selected route.'],
            ]);
        }

        if ($provider->slug === 'cpay' && trim((string) ($meta['to'] ?? '')) === '') {
            throw ValidationException::withMessages([
                'meta.to' => ['Wallet address is required for this withdrawal method.'],
            ]);
        }

        $withdrawalSettings = app(WithdrawalSettings::class);
        $approvalThresholdMinor = max(0, (int) $withdrawalSettings->manual_approval_threshold_minor);
        $approvalRequired = (bool) $withdrawalSettings->manual_approval_enabled
            && $amountMinor >= $approvalThresholdMinor;
        $withdrawalStatus = $approvalRequired
            ? WithdrawalRequest::STATUS_PENDING_APPROVAL
            : WithdrawalRequest::STATUS_APPROVED_AUTO;

        $result = DB::transaction(function () use (
            $userId,
            $walletId,
            $currencyId,
            $amountMinor,
            $idempotencyKey,
            $meta,
            $provider,
            $route,
            $approvalRequired,
            $withdrawalStatus,
        ): array {
            $result = $this->ledgerService->withdrawal(
                userId: $userId,
                walletId: $walletId,
                currencyId: $currencyId,
                walletType: Wallet::TYPE_FUNDS,
                amountMinor: $amountMinor,
                idempotencyKey: $idempotencyKey,
                meta: $meta,
                transactionScope: Transaction::SCOPE_CASH,
                transactionStatus: Transaction::STATUS_PENDING,
            );

            $transaction = $result['transaction'];

            $payment = Payment::query()->firstOrCreate(
                [
                    'provider_id' => $provider->id,
                    'type' => Payment::TYPE_WITHDRAWAL,
                    'idempotency_key' => $idempotencyKey,
                ],
                [
                    'wallet_id' => $transaction->wallet_id,
                    'user_id' => $userId,
                    'currency_id' => $currencyId,
                    'provider_currency_route_id' => $route->id,
                    'status' => Payment::STATUS_PENDING,
                    'amount' => (string) $transaction->amount,
                    'amount_minor' => (int) $transaction->amount,
                    'requested_network_code' => (string) $route->network_code,
                    'to_address' => trim((string) ($meta['to'] ?? '')) ?: null,
                    'meta' => [
                        'provider' => $provider->slug,
                        'approval_required' => $approvalRequired,
                    ],
                ],
            );

            $withdrawalRequest = WithdrawalRequest::query()->firstOrCreate(
                [
                    'transaction_id' => $transaction->id,
                ],
                [
                    'user_id' => $userId,
                    'wallet_id' => $transaction->wallet_id,
                    'currency_id' => $currencyId,
                    'provider_id' => $provider->id,
                    'provider_currency_route_id' => $route->id,
                    'payment_id' => $payment->id,
                    'status' => $withdrawalStatus,
                    'amount_minor' => $amountMinor,
                    'idempotency_key' => $idempotencyKey,
                    'requires_manual_approval' => $approvalRequired,
                    'requested_to' => trim((string) ($meta['to'] ?? '')) ?: null,
                    'requested_comment' => trim((string) ($meta['comment'] ?? '')) ?: null,
                    'meta' => [
                        'provider' => $provider->slug,
                    ],
                ],
            );

            return array_merge($result, [
                'approval_required' => $approvalRequired,
                'withdrawal_request' => $withdrawalRequest,
                'payment' => $payment,
            ]);
        });

        $withdrawalRequestId = (int) ($result['withdrawal_request']?->id ?? 0);

        if (! $approvalRequired && $withdrawalRequestId > 0) {
            ProcessWithdrawalRequestJob::dispatch($withdrawalRequestId);
        }

        return $result;
    }

    private function amountToMinor(mixed $rawAmount, int $precision): int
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
