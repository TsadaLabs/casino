<?php

namespace App\Http\Resources;

use App\Models\Currency;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Bet */
class PlayerBetResource extends JsonResource
{
    /** @var array<int, int> */
    private static array $currencyPrecisionCache = [];

    /** @var array<int, string> */
    private static array $currencyCodeCache = [];

    public function toArray(Request $request): array
    {
        $currencyId = (int) ($this->currency_id ?? 0);
        $currencyCode = $this->resolveCurrencyCode($currencyId);

        return [
            'id' => $this->id,
            'provider_id' => $this->provider_id,
            'provider' => $this->provider?->slug,
            'currency_id' => $this->currency_id,
            'currency_code' => $currencyCode,
            'game_id' => $this->game_id,
            'session_id' => $this->session_id,
            'status' => $this->status,
            'is_closed' => (bool) $this->is_closed,
            'close_reason' => $this->close_reason,
            'bet' => $this->minorToMajor((int) $this->bet_minor, $currencyId),
            'payout' => $this->minorToMajor((int) $this->payout_minor, $currencyId),
            'bet_minor' => (int) $this->bet_minor,
            'payout_minor' => (int) $this->payout_minor,
            'started_at' => $this->started_at?->toISOString(),
            'last_transaction_at' => $this->last_transaction_at?->toISOString(),
            'closed_at' => $this->closed_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    private function minorToMajor(int $amountMinor, int $currencyId): string
    {
        $precision = $this->resolveCurrencyPrecision($currencyId);

        return number_format($amountMinor / (10 ** $precision), $precision, '.', '');
    }

    private function resolveCurrencyPrecision(int $currencyId): int
    {
        if ($currencyId <= 0) {
            return 2;
        }

        if (isset(self::$currencyPrecisionCache[$currencyId])) {
            return self::$currencyPrecisionCache[$currencyId];
        }

        $precision = (int) (Currency::query()
            ->whereKey($currencyId)
            ->value('precision') ?? 2);

        self::$currencyPrecisionCache[$currencyId] = max(0, min(12, $precision));

        return self::$currencyPrecisionCache[$currencyId];
    }

    private function resolveCurrencyCode(int $currencyId): string
    {
        if ($currencyId <= 0) {
            return '';
        }

        if (isset(self::$currencyCodeCache[$currencyId])) {
            return self::$currencyCodeCache[$currencyId];
        }

        $code = (string) (Currency::query()->whereKey($currencyId)->value('code') ?? '');
        self::$currencyCodeCache[$currencyId] = strtoupper($code);

        return self::$currencyCodeCache[$currencyId];
    }
}
