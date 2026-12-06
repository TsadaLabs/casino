<?php

namespace App\Services\Bets\Resolvers;

use App\Models\Bet;
use App\Models\Currency;
use App\Models\Game;
use App\Models\Provider;
use App\Models\SlotegratorGame;
use App\Models\SlotegratorTransaction;

class SlotegratorBetAggregationKeyResolver implements ProviderBetAggregationKeyResolver
{
    private const FALLBACK_INACTIVITY_SECONDS = 600;

    private ?int $slotegratorProviderId = null;

    public function resolve(SlotegratorTransaction $transaction): BetAggregationResolution
    {
        $playerId = $this->normalizePlayerId($transaction->player_id);
        $currencyCode = strtoupper((string) $transaction->currency_code);
        $gameUuid = trim((string) ($transaction->game_uuid ?? ''));
        $sessionId = trim((string) ($transaction->session_id ?? ''));
        $roundId = trim((string) ($transaction->round_id ?? ''));
        $providerRoundId = trim((string) ($transaction->provider_round_id ?? ''));
        $currencyId = $this->resolveCurrencyId($currencyCode);
        $gameId = $this->resolveGameId($gameUuid);

        if ($roundId !== '') {
            return new BetAggregationResolution(
                source: Bet::SOURCE_ROUND_ID,
                aggregationKey: sprintf(
                    'slotegrator:round:%d:%s:%s:%s',
                    $playerId,
                    $currencyCode,
                    $gameUuid !== '' ? $gameUuid : '-',
                    $roundId
                ),
                context: [
                    'round_id' => $roundId,
                    'game_uuid' => $gameUuid !== '' ? $gameUuid : null,
                    'session_id' => $sessionId !== '' ? $sessionId : null,
                ],
            );
        }

        if ($providerRoundId !== '') {
            return new BetAggregationResolution(
                source: Bet::SOURCE_PROVIDER_ROUND_ID,
                aggregationKey: sprintf(
                    'slotegrator:provider-round:%d:%s:%s:%s',
                    $playerId,
                    $currencyCode,
                    $gameUuid !== '' ? $gameUuid : '-',
                    $providerRoundId
                ),
                context: [
                    'provider_round_id' => $providerRoundId,
                    'game_uuid' => $gameUuid !== '' ? $gameUuid : null,
                    'session_id' => $sessionId !== '' ? $sessionId : null,
                ],
            );
        }

        $existingOpen = Bet::query()
            ->where('provider_id', $this->resolveSlotegratorProviderId())
            ->where('aggregation_source', Bet::SOURCE_SESSION_GAME_PLAYER_FALLBACK)
            ->where('player_id', $playerId)
            ->where('currency_id', $currencyId)
            ->where('game_id', $gameId)
            ->where('session_id', $sessionId !== '' ? $sessionId : null)
            ->where('is_closed', false)
            ->whereNotNull('last_transaction_at')
            ->where('last_transaction_at', '>=', now()->subSeconds(self::FALLBACK_INACTIVITY_SECONDS))
            ->orderByDesc('last_transaction_at')
            ->first();

        if ($existingOpen !== null) {
            return new BetAggregationResolution(
                source: Bet::SOURCE_SESSION_GAME_PLAYER_FALLBACK,
                aggregationKey: (string) $existingOpen->aggregation_key,
                context: [
                    'game_uuid' => $gameUuid !== '' ? $gameUuid : null,
                    'session_id' => $sessionId !== '' ? $sessionId : null,
                ],
            );
        }

        return new BetAggregationResolution(
            source: Bet::SOURCE_SESSION_GAME_PLAYER_FALLBACK,
            aggregationKey: sprintf(
                'slotegrator:fallback:%d:%s:%s:%s:tx:%d',
                $playerId,
                $currencyCode,
                $gameUuid !== '' ? $gameUuid : '-',
                $sessionId !== '' ? $sessionId : '-',
                (int) $transaction->id
            ),
            context: [
                'game_uuid' => $gameUuid !== '' ? $gameUuid : null,
                'session_id' => $sessionId !== '' ? $sessionId : null,
            ],
        );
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

    private function resolveCurrencyId(string $currencyCode): ?int
    {
        if ($currencyCode === '') {
            return null;
        }

        $currencyId = Currency::query()
            ->where('code', $currencyCode)
            ->value('id');

        if (! is_int($currencyId) || $currencyId <= 0) {
            return null;
        }

        return $currencyId;
    }

    private function resolveGameId(string $gameUuid): ?int
    {
        if ($gameUuid === '') {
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
}
