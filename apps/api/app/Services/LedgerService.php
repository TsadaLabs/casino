<?php

namespace App\Services;

use App\Exceptions\LedgerOperationException;
use App\Models\LedgerEntry;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Support\Events\EventRecorder;
use App\Support\Events\EventType;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LedgerService
{
    public function __construct(
        private readonly EventRecorder $eventRecorder,
    ) {}

    public function deposit(
        int $userId,
        int $currencyId,
        string $walletType,
        int $amountMinor,
        string $idempotencyKey,
        array $meta = [],
        string $transactionScope = Transaction::SCOPE_CASH,
    ): array {
        return $this->post(
            userId: $userId,
            currencyId: $currencyId,
            walletType: $walletType,
            transactionType: Transaction::TYPE_DEPOSIT,
            transactionScope: $transactionScope,
            amountMinor: $amountMinor,
            idempotencyKey: $idempotencyKey,
            meta: $meta,
            entryType: Transaction::TYPE_DEPOSIT,
        );
    }

    public function withdrawal(
        int $userId,
        int $currencyId,
        string $walletType,
        int $amountMinor,
        string $idempotencyKey,
        array $meta = [],
        string $transactionScope = Transaction::SCOPE_CASH,
        string $transactionStatus = Transaction::STATUS_CONFIRMED,
        ?int $walletId = null,
    ): array {
        return $this->post(
            userId: $userId,
            currencyId: $currencyId,
            walletType: $walletType,
            transactionType: Transaction::TYPE_WITHDRAWAL,
            transactionScope: $transactionScope,
            amountMinor: $amountMinor,
            idempotencyKey: $idempotencyKey,
            meta: $meta,
            entryType: Transaction::TYPE_WITHDRAWAL,
            transactionStatus: $transactionStatus,
            walletId: $walletId,
        );
    }

    public function postCustom(
        int $userId,
        int $currencyId,
        string $walletType,
        string $transactionType,
        string $direction,
        int $amountMinor,
        string $idempotencyKey,
        array $meta = [],
        ?int $userBonusId = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $entryType = null,
        string $transactionScope = Transaction::SCOPE_CASH,
    ): array {
        return $this->post(
            userId: $userId,
            currencyId: $currencyId,
            walletType: $walletType,
            transactionType: $transactionType,
            transactionScope: $transactionScope,
            amountMinor: $amountMinor,
            idempotencyKey: $idempotencyKey,
            meta: $meta,
            forcedDirection: $direction,
            userBonusId: $userBonusId,
            referenceType: $referenceType,
            referenceId: $referenceId,
            entryType: $entryType,
        );
    }

    public function getBalance(int $userId, int $walletId): int
    {
        $wallet = Wallet::query()
            ->where('id', $walletId)
            ->where('user_id', $userId)
            ->first();

        if ($wallet === null) {
            throw LedgerOperationException::walletNotFound();
        }

        return (int) $wallet->balance_minor;
    }

    public function getStatement(int $userId, int $walletId, ?string $from, ?string $to, int $limit, ?int $cursor): array
    {
        $wallet = Wallet::query()
            ->where('id', $walletId)
            ->where('user_id', $userId)
            ->first();

        if ($wallet === null) {
            throw LedgerOperationException::walletNotFound();
        }

        $query = LedgerEntry::query()
            ->where('wallet_id', $wallet->id)
            ->orderByDesc('id');

        if ($from !== null) {
            $query->where('created_at', '>=', $from);
        }

        if ($to !== null) {
            $query->where('created_at', '<=', $to);
        }

        if ($cursor !== null) {
            $query->where('id', '<', $cursor);
        }

        $entries = $query
            ->limit($limit)
            ->get();

        $nextCursor = $entries->count() === $limit ? (int) $entries->last()->id : null;

        return [
            'entries' => $entries,
            'next_cursor' => $nextCursor,
        ];
    }

    private function post(
        int $userId,
        int $currencyId,
        string $walletType,
        string $transactionType,
        string $transactionScope,
        int $amountMinor,
        string $idempotencyKey,
        array $meta,
        string $transactionStatus = Transaction::STATUS_CONFIRMED,
        ?string $forcedDirection = null,
        ?int $userBonusId = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $entryType = null,
        ?int $walletId = null,
    ): array {
        return DB::transaction(function () use (
            $userId,
            $currencyId,
            $walletType,
            $transactionType,
            $transactionScope,
            $amountMinor,
            $idempotencyKey,
            $meta,
            $transactionStatus,
            $forcedDirection,
            $userBonusId,
            $referenceType,
            $referenceId,
            $entryType,
            $walletId,
        ): array {
            $walletQuery = Wallet::query()
                ->where('user_id', $userId)
                ->where('currency_id', $currencyId)
                ->where('type', $walletType);

            if ($walletId !== null) {
                $walletQuery->whereKey($walletId);
            }

            $wallet = $walletQuery
                ->lockForUpdate()
                ->first();

            if ($wallet === null) {
                throw LedgerOperationException::walletNotFound();
            }

            if ((int) $wallet->currency_id !== $currencyId) {
                throw LedgerOperationException::currencyMismatch();
            }

            $existing = Transaction::query()
                ->where('wallet_id', $wallet->id)
                ->where('type', $transactionType)
                ->where('transaction_scope', $transactionScope)
                ->where('idempotency_key', $idempotencyKey)
                ->with('ledgerEntry')
                ->first();

            if ($existing !== null && $existing->ledgerEntry !== null) {
                return [
                    'transaction' => $existing,
                    'entry' => $existing->ledgerEntry,
                    'balance_after_minor' => (int) $existing->ledgerEntry->balance_after_minor,
                    'idempotent_replay' => true,
                ];
            }

            $balanceBeforeMinor = (int) $wallet->balance_minor;

            $direction = $forcedDirection;

            if ($direction === null) {
                $direction = $transactionType === Transaction::TYPE_DEPOSIT
                    ? LedgerEntry::DIRECTION_CREDIT
                    : LedgerEntry::DIRECTION_DEBIT;
            }

            if (! in_array($direction, [LedgerEntry::DIRECTION_CREDIT, LedgerEntry::DIRECTION_DEBIT], true)) {
                throw LedgerOperationException::invalidDirection();
            }

            if ($direction === LedgerEntry::DIRECTION_DEBIT && $balanceBeforeMinor < $amountMinor) {
                $this->eventRecorder->record(EventType::TRANSACTION_WITHDRAWAL_FAILED_INSUFFICIENT_FUNDS, [
                    'user_id' => $userId,
                    'error_code' => LedgerOperationException::INSUFFICIENT_FUNDS,
                    'source' => 'ledger_service',
                    'event_details' => [
                        'wallet_id' => $wallet->id,
                        'currency_id' => $currencyId,
                        'amount_minor' => $amountMinor,
                        'balance_before_minor' => $balanceBeforeMinor,
                    ],
                ]);

                throw LedgerOperationException::insufficientFunds();
            }

            $balanceAfterMinor = $direction === LedgerEntry::DIRECTION_CREDIT
                ? $balanceBeforeMinor + $amountMinor
                : $balanceBeforeMinor - $amountMinor;

            $transaction = Transaction::query()->create([
                'user_id' => $userId,
                'wallet_id' => $wallet->id,
                'currency_id' => $currencyId,
                'transaction_scope' => $transactionScope,
                'type' => $transactionType,
                'status' => $transactionStatus,
                'amount' => $amountMinor,
                'idempotency_key' => $idempotencyKey,
                'meta' => $meta,
            ]);

            $entry = LedgerEntry::query()->create([
                'wallet_id' => $wallet->id,
                'transaction_id' => $transaction->id,
                'user_bonus_id' => $userBonusId,
                'direction' => $direction,
                'entry_type' => $entryType ?? $transactionType,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'amount_minor' => $amountMinor,
                'balance_before_minor' => $balanceBeforeMinor,
                'balance_after_minor' => $balanceAfterMinor,
                'currency_id' => $currencyId,
                'meta' => Arr::only($meta, ['provider', 'ip', 'user_agent', 'external_tx_id']),
            ]);

            $wallet->forceFill([
                'balance_minor' => $balanceAfterMinor,
            ])->save();

            Log::info('ledger.entry.created', [
                'wallet_id' => $wallet->id,
                'transaction_id' => $transaction->id,
                'direction' => $direction,
                'amount_minor' => $amountMinor,
                'balance_after_minor' => $balanceAfterMinor,
            ]);

            $this->eventRecorder->record(EventType::LEDGER_ENTRY_CREATED, [
                'user_id' => $userId,
                'source' => 'ledger_service',
                'event_details' => [
                    'wallet_id' => $wallet->id,
                    'currency_id' => $currencyId,
                    'transaction_id' => $transaction->id,
                    'transaction_type' => $transactionType,
                    'direction' => $direction,
                    'amount_minor' => $amountMinor,
                    'balance_after_minor' => $balanceAfterMinor,
                ],
            ]);

            return [
                'transaction' => $transaction,
                'entry' => $entry,
                'balance_after_minor' => $balanceAfterMinor,
                'idempotent_replay' => false,
            ];
        }, 3);
    }
}
