<?php

namespace App\Services\Bets;

use App\Models\Bet;
use App\Models\Currency;
use App\Models\Game;
use App\Models\Provider;
use App\Models\Session;
use App\Models\SlotegratorGame;
use App\Models\SlotegratorTransaction;
use App\Services\RankService;
use Illuminate\Support\Arr;

class BetProjectionCoordinator
{
    private const FALLBACK_INACTIVITY_SECONDS = 600;

    private ?int $slotegratorProviderId = null;

    public function __construct(private readonly RankService $rankService)
    {
    }

    public function projectSlotegratorTransaction(int $transactionId): void
    {
        $transaction = SlotegratorTransaction::query()->find($transactionId);

        if ($transaction === null) {
            return;
        }

        if (! $this->isRelevantForProjection($transaction)) {
            return;
        }

        $providerId = $this->resolveSlotegratorProviderId();
        $playerId = $this->normalizePlayerId($transaction->player_id);
        $currencyId = $this->resolveCurrencyId($transaction->currency_code);
        $gameId = $this->resolveGameId($transaction->game_uuid);
        $sessionId = $this->resolveSessionId($transaction->session_id);

        $bet = Bet::query()
            ->where('provider_id', $providerId)
            ->where('player_id', $playerId)
            ->where('currency_id', $currencyId)
            ->where('game_id', $gameId)
            ->where('session_id', $sessionId)
            ->where('is_closed', false)
            ->whereNotNull('last_transaction_at')
            ->where('last_transaction_at', '>=', now()->subSeconds(self::FALLBACK_INACTIVITY_SECONDS))
            ->orderByDesc('last_transaction_at')
            ->first();

        if ($bet === null) {
            $bet = Bet::query()->create([
                'provider_id' => $providerId,
                'player_id' => $playerId,
                'currency_id' => $currencyId,
                'game_id' => $gameId,
                'session_id' => $sessionId,
                'status' => Bet::STATUS_OPEN,
                'meta' => [
                    'projection' => [
                        'warnings' => [],
                    ],
                ],
            ]);
        }

        if ($transaction->bet_id !== $bet->id) {
            $transaction->forceFill(['bet_id' => $bet->id])->save();
        }

        $this->recalculateSlotegratorBet($bet);
    }

    private function recalculateSlotegratorBet(Bet $bet): void
    {
        $rows = SlotegratorTransaction::query()
            ->where('bet_id', $bet->id)
            ->orderBy('id')
            ->get();

        if ($rows->isEmpty()) {
            return;
        }

        $processedRows = $rows->where('status', SlotegratorTransaction::STATUS_PROCESSED);
        $pendingRows = $rows->where('status', SlotegratorTransaction::STATUS_PENDING_RESOLUTION);

        $totalBetMinor = (int) $processedRows->where('action', SlotegratorTransaction::ACTION_BET)->sum('amount_minor');
        $totalWinMinor = (int) $processedRows->where('action', SlotegratorTransaction::ACTION_WIN)->sum('amount_minor');
        $totalRefundMinor = (int) $processedRows->where('action', SlotegratorTransaction::ACTION_REFUND)->sum('amount_minor');
        $totalAdjustmentMinor = 0;
        $payoutMinor = $totalWinMinor + $totalRefundMinor + $totalAdjustmentMinor;

        $hasFinalFlag = $rows->contains(function (SlotegratorTransaction $row): bool {
            if (! is_array($row->request_payload)) {
                return false;
            }

            return filter_var(Arr::get($row->request_payload, 'finished'), FILTER_VALIDATE_BOOLEAN);
        });

        $status = Bet::STATUS_OPEN;
        $isClosed = false;
        $closeReason = null;
        $closedAt = null;

        if ($pendingRows->isNotEmpty()) {
            $status = Bet::STATUS_PENDING_RESOLUTION;
        } elseif ($hasFinalFlag) {
            $status = Bet::STATUS_CLOSED;
            $isClosed = true;
            $closeReason = 'provider_finished';
            $closedAt = now();
        } else {
            $latest = $rows->last();
            if ($latest !== null && $latest->created_at !== null && $latest->created_at->lt(now()->subSeconds(self::FALLBACK_INACTIVITY_SECONDS))) {
                $status = Bet::STATUS_CLOSED;
                $isClosed = true;
                $closeReason = 'timeout';
                $closedAt = now();
            }
        }

        $first = $rows->first();
        $last = $rows->last();

        $bet->forceFill([
            'player_id' => $this->normalizePlayerId($first?->player_id),
            'currency_id' => $this->resolveCurrencyId($first?->currency_code),
            'game_id' => $this->resolveGameId($first?->game_uuid),
            'session_id' => $this->resolveSessionId($first?->session_id),
            'bet_minor' => $totalBetMinor,
            'payout_minor' => $payoutMinor,
            'has_final_flag' => $hasFinalFlag,
            'status' => $status,
            'is_closed' => $isClosed,
            'close_reason' => $closeReason,
            'started_at' => $first?->created_at,
            'last_transaction_at' => $last?->created_at,
            'closed_at' => $closedAt,
        ])->save();

        $this->rankService->awardForBet($bet);
    }

    private function isRelevantForProjection(SlotegratorTransaction $transaction): bool
    {
        return in_array((string) $transaction->action, [
            SlotegratorTransaction::ACTION_BET,
            SlotegratorTransaction::ACTION_WIN,
            SlotegratorTransaction::ACTION_REFUND,
            SlotegratorTransaction::ACTION_ROLLBACK,
        ], true);
    }

    private function normalizePlayerId(?string $playerId): int
    {
        if (! is_string($playerId) || ! ctype_digit($playerId)) {
            return 0;
        }

        return (int) $playerId;
    }

    private function resolveSlotegratorProviderId(): int
    {
        if (is_int($this->slotegratorProviderId) && $this->slotegratorProviderId > 0) {
            return $this->slotegratorProviderId;
        }

        $providerId = Provider::query()
            ->where('slug', Bet::PROVIDER_SLOTEGRATOR)
            ->where('type', Provider::TYPE_GAME)
            ->value('id');

        if (! is_int($providerId) || $providerId <= 0) {
            throw new \RuntimeException('Slotegrator provider is not configured.');
        }

        $this->slotegratorProviderId = $providerId;

        return $this->slotegratorProviderId;
    }

    private function resolveCurrencyId(?string $currencyCode): ?int
    {
        if (! is_string($currencyCode) || $currencyCode === '') {
            return null;
        }

        $currencyId = Currency::query()
            ->where('code', strtoupper($currencyCode))
            ->value('id');

        if (! is_int($currencyId) || $currencyId <= 0) {
            return null;
        }

        return $currencyId;
    }

    private function resolveGameId(?string $gameUuid): ?int
    {
        if (! is_string($gameUuid) || $gameUuid === '') {
            return null;
        }

        $gameId = SlotegratorGame::query()
            ->where('uuid', $gameUuid)
            ->value('game_id');

        if (! is_int($gameId) || $gameId <= 0) {
            return null;
        }

        $exists = Game::query()->whereKey($gameId)->exists();

        return $exists ? $gameId : null;
    }

    private function resolveSessionId(?string $sessionId): ?int
    {
        if (! is_string($sessionId)) {
            return null;
        }

        $normalized = trim($sessionId);

        if ($normalized === '' || ! ctype_digit($normalized)) {
            return null;
        }

        $id = (int) $normalized;

        if ($id <= 0) {
            return null;
        }

        $exists = Session::query()->whereKey($id)->exists();

        return $exists ? $id : null;
    }
}
