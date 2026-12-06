<?php

namespace App\Services;

use App\Models\Bonus;
use App\Models\Currency;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserBonus;
use App\Models\Wallet;
use App\Support\Bonus\BonusPolicy;
use App\Support\Bonus\UserBonusStatus;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class UserBonusService
{
    public function __construct(
        private readonly LedgerService $ledgerService,
    ) {
    }

    public function issueBonusToUser(Bonus $bonus, User $user, array $context = []): UserBonus
    {
        if (!$bonus->isActive()) {
            throw new RuntimeException('Bonus must be active before issue.');
        }

        $currencyId = (int) ($bonus->currency_id ?? ($context['currency_id'] ?? 0));
        if ($currencyId < 1) {
            throw new RuntimeException('Bonus currency is required.');
        }

        return DB::transaction(function () use ($bonus, $user, $context, $currencyId): UserBonus {
            $active = UserBonus::query()
                ->where('user_id', $user->id)
                ->where('currency_id', $currencyId)
                ->where('status', UserBonusStatus::ACTIVE)
                ->lockForUpdate()
                ->first();

            $bonusAmountMinor = $this->calculateBonusAmountMinor($bonus, $context);
            if ($bonusAmountMinor <= 0) {
                throw new RuntimeException('Calculated bonus amount must be positive.');
            }

            $wageringMultiplier = $bonus->wagering_multiplier !== null
                ? (float) $bonus->wagering_multiplier
                : null;
            $wageringRequiredMinor = $wageringMultiplier !== null
                ? (int) round($bonusAmountMinor * $wageringMultiplier)
                : 0;

            $isClaimable = (bool) $bonus->is_claimable;
            $status = $isClaimable
                ? UserBonusStatus::OFFERED
                : ($active !== null ? UserBonusStatus::PENDING : UserBonusStatus::ACTIVE);
            $activationState = $this->initialActivationState(
                status: $status,
                bonusAmountMinor: $bonusAmountMinor,
                validityHours: $bonus->validity_hours !== null ? (int) $bonus->validity_hours : null,
            );

            $userBonus = UserBonus::query()->create([
                'user_id' => $user->id,
                'bonus_id' => $bonus->id,
                'currency_id' => $currencyId,
                'status' => $status,
                'is_claimable' => $isClaimable,
                'source_type' => isset($context['source_type']) ? (string) $context['source_type'] : null,
                'source_id' => isset($context['source_id']) ? (int) $context['source_id'] : null,
                'bonus_amount_minor' => $bonusAmountMinor,
                'bonus_balance_minor' => $activationState['bonus_balance_minor'],
                'locked_winnings_minor' => 0,
                'wagering_multiplier' => $wageringMultiplier,
                'wagering_required_minor' => max(0, $wageringRequiredMinor),
                'wagering_completed_minor' => 0,
                'activated_at' => $activationState['activated_at'],
                'expires_at' => $activationState['expires_at'],
                'snapshot_json' => $this->buildSnapshot($bonus),
                'meta' => isset($context['meta']) && is_array($context['meta']) ? $context['meta'] : null,
            ]);

            if ($status === UserBonusStatus::ACTIVE) {
                $this->creditIssuedBonus(
                    userBonus: $userBonus,
                    amountMinor: $bonusAmountMinor,
                    context: $context,
                );
            }

            return $userBonus->fresh();
        }, 3);
    }

    public function applyBetToActiveBonus(User $user, Currency $currency, int $betAmountMinor, array $context = []): void
    {
        if ($betAmountMinor <= 0) {
            return;
        }

        DB::transaction(function () use ($user, $currency, $betAmountMinor, $context): void {
            $userBonus = UserBonus::query()
                ->where('user_id', $user->id)
                ->where('currency_id', $currency->id)
                ->where('status', UserBonusStatus::ACTIVE)
                ->lockForUpdate()
                ->first();

            if ($userBonus === null) {
                return;
            }

            $contributionMinor = isset($context['wagering_contribution_minor'])
                ? max(0, (int) $context['wagering_contribution_minor'])
                : $betAmountMinor;

            $nextCompleted = min(
                (int) $userBonus->wagering_required_minor,
                (int) $userBonus->wagering_completed_minor + $contributionMinor,
            );

            $usesBonusBalance = (bool) ($context['uses_bonus_balance'] ?? true);
            if ($usesBonusBalance && (int) $userBonus->bonus_balance_minor > 0) {
                $bonusDebit = min((int) $userBonus->bonus_balance_minor, $betAmountMinor);

                if ($bonusDebit > 0) {
                    $walletType = $this->ensureWalletBucket($user->id, (int) $currency->id, Wallet::bonusAvailableAliases(), Wallet::TYPE_BONUS_AVAILABLE);

                    $this->ledgerService->postCustom(
                        userId: (int) $user->id,
                        currencyId: (int) $currency->id,
                        walletType: $walletType,
                        transactionType: 'bonus_bet_debit',
                        direction: 'debit',
                        amountMinor: $bonusDebit,
                        idempotencyKey: $this->buildIdempotencyKey('bonus_bet', (int) $userBonus->id),
                        meta: $this->buildMeta($context, ['user_bonus_id' => $userBonus->id]),
                        userBonusId: (int) $userBonus->id,
                        entryType: 'bonus_bet_debit',
                        transactionScope: Transaction::SCOPE_BONUS,
                    );

                    $userBonus->bonus_balance_minor = max(0, (int) $userBonus->bonus_balance_minor - $bonusDebit);
                }
            }

            $userBonus->wagering_completed_minor = $nextCompleted;
            $userBonus->save();

            if (
                (int) $userBonus->wagering_required_minor > 0
                && (int) $userBonus->wagering_completed_minor >= (int) $userBonus->wagering_required_minor
            ) {
                $this->completeBonus($userBonus, $context);
            }
        }, 3);
    }

    public function lockBonusWin(UserBonus $userBonus, int $winAmountMinor, array $context = []): void
    {
        if ($winAmountMinor <= 0) {
            return;
        }

        DB::transaction(function () use ($userBonus, $winAmountMinor, $context): void {
            $locked = UserBonus::query()->lockForUpdate()->findOrFail($userBonus->id);

            if ($locked->status !== UserBonusStatus::ACTIVE) {
                throw new RuntimeException('Only active bonuses can lock winnings.');
            }

            $walletType = $this->ensureWalletBucket((int) $locked->user_id, (int) $locked->currency_id, [Wallet::TYPE_BONUS_LOCKED], Wallet::TYPE_BONUS_LOCKED);

            $this->ledgerService->postCustom(
                userId: (int) $locked->user_id,
                currencyId: (int) $locked->currency_id,
                walletType: $walletType,
                transactionType: 'bonus_win_lock',
                direction: 'credit',
                amountMinor: $winAmountMinor,
                idempotencyKey: $this->buildIdempotencyKey('bonus_win_lock', (int) $locked->id),
                meta: $this->buildMeta($context, ['user_bonus_id' => $locked->id]),
                userBonusId: (int) $locked->id,
                entryType: 'bonus_win_lock',
                transactionScope: Transaction::SCOPE_BONUS,
            );

            $locked->locked_winnings_minor = (int) $locked->locked_winnings_minor + $winAmountMinor;
            $locked->save();
        }, 3);
    }

    public function completeBonus(UserBonus $userBonus, array $context = []): void
    {
        DB::transaction(function () use ($userBonus, $context): void {
            $locked = UserBonus::query()->lockForUpdate()->findOrFail($userBonus->id);

            if ($locked->status !== UserBonusStatus::ACTIVE) {
                throw new RuntimeException('Bonus can be completed only from active status.');
            }

            $userId = (int) $locked->user_id;
            $currencyId = (int) $locked->currency_id;
            $completionMode = (string) data_get($locked->snapshot_json, 'completion_mode', '');
            $convertBonusBalance = $completionMode === BonusPolicy::COMPLETION_MODE_RELEASE_BONUS_AND_WINNINGS;

            if ((int) $locked->locked_winnings_minor > 0) {
                $this->transferBetweenWalletBuckets(
                    userId: $userId,
                    currencyId: $currencyId,
                    fromWalletType: $this->ensureWalletBucket($userId, $currencyId, [Wallet::TYPE_BONUS_LOCKED], Wallet::TYPE_BONUS_LOCKED),
                    toWalletType: $this->ensureWalletBucket($userId, $currencyId, Wallet::realAvailableAliases(), Wallet::TYPE_REAL_AVAILABLE),
                    amountMinor: (int) $locked->locked_winnings_minor,
                    debitTransactionType: 'bonus_release',
                    creditTransactionType: 'bonus_release',
                    userBonusId: (int) $locked->id,
                    entryType: 'bonus_release',
                    context: $context,
                );
            }

            if ((int) $locked->bonus_balance_minor > 0) {
                if ($convertBonusBalance) {
                    $this->transferBetweenWalletBuckets(
                        userId: $userId,
                        currencyId: $currencyId,
                        fromWalletType: $this->ensureWalletBucket($userId, $currencyId, Wallet::bonusAvailableAliases(), Wallet::TYPE_BONUS_AVAILABLE),
                        toWalletType: $this->ensureWalletBucket($userId, $currencyId, Wallet::realAvailableAliases(), Wallet::TYPE_REAL_AVAILABLE),
                        amountMinor: (int) $locked->bonus_balance_minor,
                        debitTransactionType: 'bonus_release',
                        creditTransactionType: 'bonus_release',
                        userBonusId: (int) $locked->id,
                        entryType: 'bonus_release',
                        context: $context,
                    );
                } else {
                    $this->ledgerService->postCustom(
                        userId: $userId,
                        currencyId: $currencyId,
                        walletType: $this->ensureWalletBucket($userId, $currencyId, Wallet::bonusAvailableAliases(), Wallet::TYPE_BONUS_AVAILABLE),
                        transactionType: 'bonus_forfeit',
                        direction: 'debit',
                        amountMinor: (int) $locked->bonus_balance_minor,
                        idempotencyKey: $this->buildIdempotencyKey('bonus_complete_forfeit', (int) $locked->id),
                        meta: $this->buildMeta($context, ['user_bonus_id' => $locked->id]),
                        userBonusId: (int) $locked->id,
                        entryType: 'bonus_forfeit',
                        transactionScope: Transaction::SCOPE_BONUS,
                    );
                }
            }

            $locked->forceFill([
                'status' => UserBonusStatus::COMPLETED,
                'bonus_balance_minor' => 0,
                'locked_winnings_minor' => 0,
                'wagering_completed_minor' => max((int) $locked->wagering_completed_minor, (int) $locked->wagering_required_minor),
                'completed_at' => now(),
                'cancel_reason' => null,
                'cancelled_at' => null,
            ])->save();

            $this->activateNextPendingBonus($userId, $currencyId, $context);
        }, 3);
    }

    public function forfeitBonus(UserBonus $userBonus, string $reason, array $context = []): void
    {
        $this->closeBonus($userBonus, UserBonusStatus::FORFEITED, $reason, $context);
    }

    public function cancelBonus(UserBonus $userBonus, string $reason = 'cancelled', array $context = []): void
    {
        if ($userBonus->status === UserBonusStatus::ACTIVE) {
            $this->closeBonus($userBonus, UserBonusStatus::CANCELLED, $reason, $context);

            return;
        }

        if (!in_array($userBonus->status, [UserBonusStatus::OFFERED, UserBonusStatus::PENDING], true)) {
            throw new RuntimeException('Bonus can be cancelled only from offered, pending, or active status.');
        }

        DB::transaction(function () use ($userBonus, $reason): void {
            $locked = UserBonus::query()->lockForUpdate()->findOrFail($userBonus->id);

            if (!in_array($locked->status, [UserBonusStatus::OFFERED, UserBonusStatus::PENDING], true)) {
                throw new RuntimeException('Bonus can be cancelled only from offered or pending status.');
            }

            $locked->forceFill([
                'status' => UserBonusStatus::CANCELLED,
                'cancel_reason' => $reason,
                'cancelled_at' => now(),
            ])->save();
        }, 3);
    }

    public function expireBonus(UserBonus $userBonus): void
    {
        $this->closeBonus($userBonus, UserBonusStatus::EXPIRED, 'expired', []);
    }

    public function getActiveUserBonus(User $user, int $currencyId): ?UserBonus
    {
        return UserBonus::query()
            ->where('user_id', $user->id)
            ->where('currency_id', $currencyId)
            ->where('status', UserBonusStatus::ACTIVE)
            ->first();
    }

    private function closeBonus(UserBonus $userBonus, string $targetStatus, string $reason, array $context): void
    {
        DB::transaction(function () use ($userBonus, $targetStatus, $reason, $context): void {
            $locked = UserBonus::query()->lockForUpdate()->findOrFail($userBonus->id);

            if ($locked->status !== UserBonusStatus::ACTIVE) {
                throw new RuntimeException('Bonus can be closed only from active status.');
            }

            $userId = (int) $locked->user_id;
            $currencyId = (int) $locked->currency_id;

            if ((int) $locked->bonus_balance_minor > 0) {
                $this->ledgerService->postCustom(
                    userId: $userId,
                    currencyId: $currencyId,
                    walletType: $this->ensureWalletBucket($userId, $currencyId, Wallet::bonusAvailableAliases(), Wallet::TYPE_BONUS_AVAILABLE),
                    transactionType: $targetStatus === UserBonusStatus::EXPIRED ? 'bonus_expire' : 'bonus_forfeit',
                    direction: 'debit',
                    amountMinor: (int) $locked->bonus_balance_minor,
                    idempotencyKey: $this->buildIdempotencyKey('bonus_close_balance', (int) $locked->id),
                    meta: $this->buildMeta($context, ['user_bonus_id' => $locked->id, 'reason' => $reason]),
                    userBonusId: (int) $locked->id,
                    entryType: $targetStatus === UserBonusStatus::EXPIRED ? 'bonus_expire' : 'bonus_forfeit',
                    transactionScope: Transaction::SCOPE_BONUS,
                );
            }

            if ((int) $locked->locked_winnings_minor > 0) {
                $this->ledgerService->postCustom(
                    userId: $userId,
                    currencyId: $currencyId,
                    walletType: $this->ensureWalletBucket($userId, $currencyId, [Wallet::TYPE_BONUS_LOCKED], Wallet::TYPE_BONUS_LOCKED),
                    transactionType: $targetStatus === UserBonusStatus::EXPIRED ? 'bonus_expire' : 'bonus_forfeit',
                    direction: 'debit',
                    amountMinor: (int) $locked->locked_winnings_minor,
                    idempotencyKey: $this->buildIdempotencyKey('bonus_close_locked', (int) $locked->id),
                    meta: $this->buildMeta($context, ['user_bonus_id' => $locked->id, 'reason' => $reason]),
                    userBonusId: (int) $locked->id,
                    entryType: $targetStatus === UserBonusStatus::EXPIRED ? 'bonus_expire' : 'bonus_forfeit',
                    transactionScope: Transaction::SCOPE_BONUS,
                );
            }

            $locked->forceFill([
                'status' => $targetStatus,
                'bonus_balance_minor' => 0,
                'locked_winnings_minor' => 0,
                'cancel_reason' => $reason,
                'cancelled_at' => $targetStatus === UserBonusStatus::FORFEITED || $targetStatus === UserBonusStatus::CANCELLED
                    ? now()
                    : null,
            ])->save();

            $this->activateNextPendingBonus($userId, $currencyId, $context);
        }, 3);
    }

    /**
     * @return array{bonus_balance_minor: int, activated_at: \Illuminate\Support\Carbon|null, expires_at: \Illuminate\Support\Carbon|null}
     */
    private function initialActivationState(string $status, int $bonusAmountMinor, ?int $validityHours): array
    {
        if ($status !== UserBonusStatus::ACTIVE) {
            return [
                'bonus_balance_minor' => 0,
                'activated_at' => null,
                'expires_at' => null,
            ];
        }

        $now = now();

        return [
            'bonus_balance_minor' => $bonusAmountMinor,
            'activated_at' => $now,
            'expires_at' => $validityHours !== null ? $now->copy()->addHours($validityHours) : null,
        ];
    }

    private function creditIssuedBonus(UserBonus $userBonus, int $amountMinor, array $context): void
    {
        if ($amountMinor <= 0) {
            return;
        }

        $walletType = $this->ensureWalletBucket((int) $userBonus->user_id, (int) $userBonus->currency_id, Wallet::bonusAvailableAliases(), Wallet::TYPE_BONUS_AVAILABLE);

        $this->ledgerService->postCustom(
            userId: (int) $userBonus->user_id,
            currencyId: (int) $userBonus->currency_id,
            walletType: $walletType,
            transactionType: 'bonus_issue',
            direction: 'credit',
            amountMinor: $amountMinor,
            idempotencyKey: $this->buildIdempotencyKey('bonus_issue', (int) $userBonus->id),
            meta: $this->buildMeta($context, ['user_bonus_id' => $userBonus->id]),
            userBonusId: (int) $userBonus->id,
            entryType: 'bonus_issue',
            transactionScope: Transaction::SCOPE_BONUS,
        );
    }

    private function activateNextPendingBonus(int $userId, int $currencyId, array $context): void
    {
        $active = UserBonus::query()
            ->where('user_id', $userId)
            ->where('currency_id', $currencyId)
            ->where('status', UserBonusStatus::ACTIVE)
            ->lockForUpdate()
            ->exists();

        if ($active) {
            return;
        }

        $pending = UserBonus::query()
            ->where('user_id', $userId)
            ->where('currency_id', $currencyId)
            ->where('status', UserBonusStatus::PENDING)
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        if ($pending === null) {
            return;
        }

        $validityHours = data_get($pending->snapshot_json, 'validity_hours');
        $activationState = $this->initialActivationState(
            status: UserBonusStatus::ACTIVE,
            bonusAmountMinor: (int) $pending->bonus_amount_minor,
            validityHours: is_numeric($validityHours) ? (int) $validityHours : null,
        );

        $pending->forceFill([
            'status' => UserBonusStatus::ACTIVE,
            'bonus_balance_minor' => $activationState['bonus_balance_minor'],
            'activated_at' => $activationState['activated_at'],
            'expires_at' => $activationState['expires_at'],
        ])->save();

        $this->creditIssuedBonus(
            userBonus: $pending,
            amountMinor: (int) $pending->bonus_amount_minor,
            context: $context,
        );
    }

    /**
     * @param list<string> $aliases
     */
    private function ensureWalletBucket(int $userId, int $currencyId, array $aliases, string $createType): string
    {
        $wallet = Wallet::query()
            ->where('user_id', $userId)
            ->where('currency_id', $currencyId)
            ->whereIn('type', $aliases)
            ->orderByRaw("case when type = ? then 0 else 1 end", [$aliases[0]])
            ->first();

        if ($wallet !== null) {
            return (string) $wallet->type;
        }

        Wallet::query()->create([
            'user_id' => $userId,
            'currency_id' => $currencyId,
            'type' => $createType,
            'balance_minor' => 0,
        ]);

        return $createType;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSnapshot(Bonus $bonus): array
    {
        return [
            'id' => $bonus->id,
            'code' => $bonus->code,
            'name' => $bonus->name,
            'type' => $bonus->type,
            'percentage' => $bonus->percentage,
            'amount_minor' => $bonus->amount_minor,
            'max_bonus_amount_minor' => $bonus->max_bonus_amount_minor,
            'min_deposit_amount_minor' => $bonus->min_deposit_amount_minor,
            'wagering_multiplier' => $bonus->wagering_multiplier,
            'validity_hours' => $bonus->validity_hours,
            'wallet_mode' => $bonus->wallet_mode,
            'bonus_mode' => $bonus->bonus_mode,
            'win_mode' => $bonus->win_mode,
            'completion_mode' => $bonus->completion_mode,
            'is_claimable' => (bool) $bonus->is_claimable,
            'bonus_config_json' => $bonus->bonus_config_json,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildMeta(array $context, array $extra = []): array
    {
        $meta = isset($context['meta']) && is_array($context['meta']) ? $context['meta'] : [];

        return array_merge($meta, $extra);
    }

    private function calculateBonusAmountMinor(Bonus $bonus, array $context): int
    {
        if ($bonus->amount_minor !== null) {
            return max(0, (int) $bonus->amount_minor);
        }

        if ($bonus->percentage !== null) {
            $depositAmount = (int) ($context['deposit_amount_minor'] ?? 0);
            if ($depositAmount <= 0) {
                return 0;
            }

            $calculated = (int) floor($depositAmount * ((float) $bonus->percentage / 100));

            if ($bonus->max_bonus_amount_minor !== null) {
                $calculated = min($calculated, (int) $bonus->max_bonus_amount_minor);
            }

            return max(0, $calculated);
        }

        return 0;
    }

    private function buildIdempotencyKey(string $prefix, int $userBonusId): string
    {
        return $prefix.':'.$userBonusId;
    }

    private function transferBetweenWalletBuckets(
        int $userId,
        int $currencyId,
        string $fromWalletType,
        string $toWalletType,
        int $amountMinor,
        string $debitTransactionType,
        string $creditTransactionType,
        int $userBonusId,
        string $entryType,
        array $context,
    ): void {
        if ($amountMinor <= 0) {
            return;
        }

        $this->ledgerService->postCustom(
            userId: $userId,
            currencyId: $currencyId,
            walletType: $fromWalletType,
            transactionType: $debitTransactionType,
            direction: 'debit',
            amountMinor: $amountMinor,
            idempotencyKey: $this->buildIdempotencyKey($entryType.'_debit', $userBonusId),
            meta: $this->buildMeta($context, ['user_bonus_id' => $userBonusId]),
            userBonusId: $userBonusId,
            entryType: $entryType,
            transactionScope: Transaction::SCOPE_BONUS,
        );

        $this->ledgerService->postCustom(
            userId: $userId,
            currencyId: $currencyId,
            walletType: $toWalletType,
            transactionType: $creditTransactionType,
            direction: 'credit',
            amountMinor: $amountMinor,
            idempotencyKey: $this->buildIdempotencyKey($entryType.'_credit', $userBonusId),
            meta: $this->buildMeta($context, ['user_bonus_id' => $userBonusId]),
            userBonusId: $userBonusId,
            entryType: $entryType,
            transactionScope: Transaction::SCOPE_BONUS,
        );
    }
}
