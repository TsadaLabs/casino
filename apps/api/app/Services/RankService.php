<?php

namespace App\Services;

use App\Models\Bet;
use App\Models\CasinoRank;
use App\Models\Currency;
use App\Models\RankCurrencyXpRate;
use App\Models\RankXpEntry;
use App\Models\User;
use App\Models\UserRankProgress;
use Illuminate\Support\Facades\DB;

class RankService
{
    public function ensureProgress(User|int $user): UserRankProgress
    {
        $userId = $user instanceof User ? (int) $user->id : $user;

        return DB::transaction(function () use ($userId): UserRankProgress {
            $progress = UserRankProgress::query()
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if ($progress === null) {
                $progress = UserRankProgress::query()->create([
                    'user_id' => $userId,
                    'rank_id' => $this->rankForXp(0)?->id,
                    'lifetime_xp' => 0,
                    'rank_assigned_at' => now(),
                ]);
            }

            return $this->refreshRank($progress);
        });
    }

    public function awardForBet(Bet $bet): ?UserRankProgress
    {
        if ((int) $bet->player_id <= 0 || (int) $bet->currency_id <= 0 || (int) $bet->bet_minor <= 0) {
            return null;
        }

        return DB::transaction(function () use ($bet): ?UserRankProgress {
            $progress = $this->ensureProgress((int) $bet->player_id);

            $entry = RankXpEntry::query()
                ->where('bet_id', $bet->id)
                ->lockForUpdate()
                ->first();

            if ($entry === null) {
                $entry = RankXpEntry::query()->create([
                    'user_id' => (int) $bet->player_id,
                    'rank_id' => $progress->rank_id,
                    'currency_id' => (int) $bet->currency_id,
                    'bet_id' => (int) $bet->id,
                    'source_type' => 'bet',
                    'source_id' => (int) $bet->id,
                    'xp_delta' => 0,
                    'awarded_wager_minor' => 0,
                    'xp_per_major_unit' => $this->xpPerMajorUnit((int) $bet->currency_id),
                    'meta' => [],
                ]);
            }

            $alreadyAwardedMinor = (int) $entry->awarded_wager_minor;
            $targetAwardedMinor = max(0, (int) $bet->bet_minor);
            $wagerDeltaMinor = $targetAwardedMinor - $alreadyAwardedMinor;

            if ($wagerDeltaMinor <= 0) {
                return $progress->loadMissing('rank');
            }

            $xpPerMajorUnit = $this->xpPerMajorUnit((int) $bet->currency_id);
            $targetXp = $this->wagerMinorToXp($targetAwardedMinor, (int) $bet->currency_id, $xpPerMajorUnit);
            $xpDelta = max(0, $targetXp - (int) $entry->xp_delta);

            $entry->forceFill([
                'rank_id' => $progress->rank_id,
                'currency_id' => (int) $bet->currency_id,
                'xp_delta' => $targetXp,
                'awarded_wager_minor' => $targetAwardedMinor,
                'xp_per_major_unit' => $xpPerMajorUnit,
                'meta' => [
                    'last_wager_delta_minor' => $wagerDeltaMinor,
                    'last_xp_delta' => $xpDelta,
                    'bet_minor' => (int) $bet->bet_minor,
                    'payout_minor' => (int) $bet->payout_minor,
                ],
            ])->save();

            if ($xpDelta <= 0) {
                return $progress->loadMissing('rank');
            }

            $progress->lifetime_xp = (int) $progress->lifetime_xp + $xpDelta;

            return $this->refreshRank($progress);
        });
    }

    /**
     * @return array{progress: UserRankProgress, next_rank: CasinoRank|null, ranks: \Illuminate\Support\Collection<int, CasinoRank>}
     */
    public function progressPayload(User|int $user): array
    {
        $progress = $this->ensureProgress($user)->loadMissing('rank');
        $ranks = CasinoRank::query()
            ->where('is_active', true)
            ->orderBy('threshold_xp')
            ->orderBy('id')
            ->get();

        $nextRank = $ranks->first(
            fn (CasinoRank $rank): bool => (int) $rank->threshold_xp > (int) $progress->lifetime_xp,
        );

        return [
            'progress' => $progress,
            'next_rank' => $nextRank,
            'ranks' => $ranks,
        ];
    }

    private function refreshRank(UserRankProgress $progress): UserRankProgress
    {
        $rank = $this->rankForXp((int) $progress->lifetime_xp);
        $rankId = $rank?->id;

        if ((int) $progress->rank_id !== (int) $rankId) {
            $progress->rank_id = $rankId;
            $progress->rank_assigned_at = now();
        }

        $progress->save();

        return $progress->refresh()->loadMissing('rank');
    }

    private function rankForXp(int $xp): ?CasinoRank
    {
        return CasinoRank::query()
            ->where('is_active', true)
            ->where('threshold_xp', '<=', max(0, $xp))
            ->orderByDesc('threshold_xp')
            ->orderByDesc('id')
            ->first();
    }

    private function xpPerMajorUnit(int $currencyId): string
    {
        $rate = RankCurrencyXpRate::query()
            ->where('currency_id', $currencyId)
            ->value('xp_per_major_unit');

        return (string) ($rate ?? '1');
    }

    private function wagerMinorToXp(int $wagerMinor, int $currencyId, string $xpPerMajorUnit): int
    {
        $precision = (int) (Currency::query()->whereKey($currencyId)->value('precision') ?? 2);
        $precision = max(0, min(12, $precision));
        $major = $wagerMinor / (10 ** $precision);

        return max(0, (int) floor($major * (float) $xpPerMajorUnit));
    }
}
