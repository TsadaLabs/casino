<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Transaction;
use App\Models\WithdrawalRequest;
use App\Services\PaymentProviders\CpayWithdrawalHandler;
use App\Services\PaymentProviders\DummyWithdrawalHandler;
use App\Services\PaymentProviders\WithdrawalProviderHandler;
use App\Support\Events\EventRecorder;
use App\Support\Events\EventType;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class WithdrawalExecutionService
{
    public function __construct(
        private readonly DummyWithdrawalHandler $dummyWithdrawalHandler,
        private readonly CpayWithdrawalHandler $cpayWithdrawalHandler,
        private readonly LedgerService $ledgerService,
        private readonly EventRecorder $eventRecorder,
    ) {}

    public function execute(int $withdrawalRequestId): void
    {
        $claimableStatuses = [
            WithdrawalRequest::STATUS_APPROVED_AUTO,
            WithdrawalRequest::STATUS_APPROVED_MANUAL,
        ];

        $claimed = WithdrawalRequest::query()
            ->whereKey($withdrawalRequestId)
            ->whereIn('status', $claimableStatuses)
            ->update([
                'status' => WithdrawalRequest::STATUS_PROCESSING,
            ]);

        if ($claimed < 1) {
            $this->eventRecorder->record(EventType::WITHDRAWAL_REQUEST_PROCESSING_SKIPPED, [
                'source' => 'withdrawal_execution',
                'event_details' => [
                    'withdrawal_request_id' => $withdrawalRequestId,
                    'reason' => 'not_claimable',
                ],
            ]);

            return;
        }

        $withdrawalRequest = WithdrawalRequest::query()
            ->with(['provider', 'providerCurrencyRoute', 'currency', 'wallet', 'payment', 'transaction'])
            ->find($withdrawalRequestId);

        if ($withdrawalRequest === null) {
            return;
        }

        $this->eventRecorder->record(EventType::WITHDRAWAL_REQUEST_PROCESSING_STARTED, [
            'user_id' => (int) $withdrawalRequest->user_id,
            'provider_name' => (string) ($withdrawalRequest->provider?->slug ?? ''),
            'source' => 'withdrawal_execution',
            'event_details' => [
                'withdrawal_request_id' => (int) $withdrawalRequest->id,
                'payment_id' => (int) ($withdrawalRequest->payment_id ?? 0),
                'transaction_id' => (int) ($withdrawalRequest->transaction_id ?? 0),
                'status' => (string) $withdrawalRequest->status,
            ],
        ]);

        if ($withdrawalRequest->payment !== null) {
            $withdrawalRequest->payment->forceFill([
                'status' => Payment::STATUS_PROCESSING,
            ])->save();
        }

        if ($withdrawalRequest->transaction !== null) {
            $withdrawalRequest->transaction->forceFill([
                'status' => Transaction::STATUS_PENDING,
            ])->save();
        }

        try {
            $result = $this->resolveHandler($withdrawalRequest)->execute($withdrawalRequest);
            $this->applyResult($withdrawalRequestId, $result);
        } catch (Throwable $exception) {
            report($exception);
            $this->markFailedAndRefund($withdrawalRequestId, $exception->getMessage());
        }
    }

    private function resolveHandler(WithdrawalRequest $withdrawalRequest): WithdrawalProviderHandler
    {
        $slug = strtolower((string) ($withdrawalRequest->provider?->slug ?? ''));

        return match ($slug) {
            'dummy' => $this->dummyWithdrawalHandler,
            'cpay' => $this->cpayWithdrawalHandler,
            default => throw new \RuntimeException('Unsupported withdrawal provider: '.$slug),
        };
    }

    /**
     * @param array{status: string, provider_payment_id: ?string, provider_transaction_id: ?string, request_payload: array<string, mixed>|null, response_payload: array<string, mixed>|null} $result
     */
    private function applyResult(int $withdrawalRequestId, array $result): void
    {
        DB::transaction(function () use ($withdrawalRequestId, $result): void {
            /** @var WithdrawalRequest|null $withdrawalRequest */
            $withdrawalRequest = WithdrawalRequest::query()
                ->whereKey($withdrawalRequestId)
                ->with(['provider', 'payment', 'transaction'])
                ->lockForUpdate()
                ->first();

            if ($withdrawalRequest === null) {
                return;
            }

            $status = (string) Arr::get($result, 'status', WithdrawalRequest::STATUS_PROCESSING);

            if ($status === WithdrawalRequest::STATUS_CONFIRMED) {
                $withdrawalRequest->forceFill([
                    'status' => WithdrawalRequest::STATUS_CONFIRMED,
                    'processed_at' => now(),
                ])->save();

                $this->eventRecorder->record(EventType::WITHDRAWAL_REQUEST_CONFIRMED, [
                    'user_id' => (int) $withdrawalRequest->user_id,
                    'provider_name' => (string) ($withdrawalRequest->provider?->slug ?? ''),
                    'source' => 'withdrawal_execution',
                    'event_details' => [
                        'withdrawal_request_id' => (int) $withdrawalRequest->id,
                        'payment_id' => (int) ($withdrawalRequest->payment_id ?? 0),
                        'transaction_id' => (int) ($withdrawalRequest->transaction_id ?? 0),
                        'provider_payment_id' => Arr::get($result, 'provider_payment_id'),
                        'provider_transaction_id' => Arr::get($result, 'provider_transaction_id'),
                    ],
                ]);

                if ($withdrawalRequest->payment !== null) {
                    $withdrawalRequest->payment->forceFill([
                        'status' => Payment::STATUS_CONFIRMED,
                        'provider_payment_id' => Arr::get($result, 'provider_payment_id'),
                        'provider_transaction_id' => Arr::get($result, 'provider_transaction_id'),
                        'request_payload' => Arr::get($result, 'request_payload'),
                        'response_payload' => Arr::get($result, 'response_payload'),
                        'confirmed_at' => now(),
                    ])->save();
                }

                if ($withdrawalRequest->transaction !== null) {
                    $withdrawalRequest->transaction->forceFill([
                        'status' => Transaction::STATUS_CONFIRMED,
                    ])->save();
                }

                return;
            }

            $withdrawalRequest->forceFill([
                'status' => WithdrawalRequest::STATUS_PROCESSING,
            ])->save();

            if ($withdrawalRequest->payment !== null) {
                $withdrawalRequest->payment->forceFill([
                    'status' => Payment::STATUS_PROCESSING,
                    'provider_payment_id' => Arr::get($result, 'provider_payment_id'),
                    'provider_transaction_id' => Arr::get($result, 'provider_transaction_id'),
                    'request_payload' => Arr::get($result, 'request_payload'),
                    'response_payload' => Arr::get($result, 'response_payload'),
                ])->save();
            }

            if ($withdrawalRequest->transaction !== null) {
                $withdrawalRequest->transaction->forceFill([
                    'status' => Transaction::STATUS_PENDING,
                ])->save();
            }

            $this->eventRecorder->record(EventType::WITHDRAWAL_REQUEST_PROCESSING_STARTED, [
                'user_id' => (int) $withdrawalRequest->user_id,
                'provider_name' => (string) ($withdrawalRequest->provider?->slug ?? ''),
                'source' => 'withdrawal_execution',
                'event_details' => [
                    'withdrawal_request_id' => (int) $withdrawalRequest->id,
                    'payment_id' => (int) ($withdrawalRequest->payment_id ?? 0),
                    'transaction_id' => (int) ($withdrawalRequest->transaction_id ?? 0),
                    'provider_payment_id' => Arr::get($result, 'provider_payment_id'),
                    'provider_transaction_id' => Arr::get($result, 'provider_transaction_id'),
                    'status' => 'provider_processing',
                ],
            ]);
        });
    }

    private function markFailedAndRefund(int $withdrawalRequestId, string $reason): void
    {
        DB::transaction(function () use ($withdrawalRequestId, $reason): void {
            /** @var WithdrawalRequest|null $withdrawalRequest */
            $withdrawalRequest = WithdrawalRequest::query()
                ->whereKey($withdrawalRequestId)
                ->with(['wallet', 'payment', 'transaction', 'provider'])
                ->lockForUpdate()
                ->first();

            if ($withdrawalRequest === null) {
                return;
            }

            if (in_array($withdrawalRequest->status, [WithdrawalRequest::STATUS_CONFIRMED, WithdrawalRequest::STATUS_FAILED], true)) {
                return;
            }

            if ($withdrawalRequest->wallet !== null) {
                $this->ledgerService->deposit(
                    userId: (int) $withdrawalRequest->user_id,
                    currencyId: (int) $withdrawalRequest->currency_id,
                    walletType: (string) $withdrawalRequest->wallet->type,
                    amountMinor: (int) $withdrawalRequest->amount_minor,
                    idempotencyKey: 'wr:provider-fail:'.$withdrawalRequest->id,
                    meta: [
                        'provider' => $withdrawalRequest->provider?->slug,
                        'reason' => 'provider_fail',
                        'error' => $reason,
                        'withdrawal_request_id' => $withdrawalRequest->id,
                    ],
                    transactionScope: Transaction::SCOPE_CASH,
                );
            }

            $withdrawalRequest->forceFill([
                'status' => WithdrawalRequest::STATUS_FAILED,
                'processed_at' => now(),
                'meta' => array_merge(
                    is_array($withdrawalRequest->meta) ? $withdrawalRequest->meta : [],
                    ['failure_reason' => $reason],
                ),
            ])->save();

            if ($withdrawalRequest->payment !== null) {
                $withdrawalRequest->payment->forceFill([
                    'status' => Payment::STATUS_FAILED,
                    'failed_at' => now(),
                    'response_payload' => [
                        'error' => $reason,
                    ],
                ])->save();
            }

            if ($withdrawalRequest->transaction !== null) {
                $withdrawalRequest->transaction->forceFill([
                    'status' => Transaction::STATUS_FAILED,
                ])->save();
            }

            $incidentId = (string) Str::uuid();

            $this->eventRecorder->record(EventType::WITHDRAWAL_REQUEST_FAILED, [
                'user_id' => (int) $withdrawalRequest->user_id,
                'incident_id' => $incidentId,
                'error_code' => 'provider_execution_error',
                'provider_name' => (string) ($withdrawalRequest->provider?->slug ?? ''),
                'source' => 'withdrawal_execution',
                'event_details' => [
                    'withdrawal_request_id' => (int) $withdrawalRequest->id,
                    'payment_id' => (int) ($withdrawalRequest->payment_id ?? 0),
                    'transaction_id' => (int) ($withdrawalRequest->transaction_id ?? 0),
                    'reason' => $reason,
                ],
            ]);

            $this->eventRecorder->record(EventType::WITHDRAWAL_REQUEST_REFUND_ISSUED, [
                'user_id' => (int) $withdrawalRequest->user_id,
                'provider_name' => (string) ($withdrawalRequest->provider?->slug ?? ''),
                'source' => 'withdrawal_execution',
                'event_details' => [
                    'withdrawal_request_id' => (int) $withdrawalRequest->id,
                    'amount_minor' => (int) $withdrawalRequest->amount_minor,
                    'reason' => 'provider_fail',
                ],
            ]);
        });
    }
}
