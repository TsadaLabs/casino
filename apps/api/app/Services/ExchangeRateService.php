<?php

namespace App\Services;

use App\Exceptions\BinanceApiException;
use App\Models\Currency;
use App\Models\ExchangeRate;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ExchangeRateService
{
    public function __construct(
        private readonly BinanceExchangeRateClient $client,
    ) {
    }

    /**
     * @return array{symbols_seen: int, rows_inserted: int, fetched_at: string}
     */
    public function syncFromBinance(): array
    {
        $incidentId = (string) Str::uuid();

        try {
            $currencies = Currency::query()
                ->where('is_enabled', true)
                ->get(['id', 'code']);

            $codeToId = [];
            foreach ($currencies as $currency) {
                $code = strtoupper((string) $currency->code);
                if ($code !== '') {
                    $codeToId[$code] = (int) $currency->id;
                }
            }

            if (count($codeToId) < 2) {
                $now = now();

                return [
                    'symbols_seen' => 0,
                    'rows_inserted' => 0,
                    'fetched_at' => $now->toIso8601String(),
                ];
            }

            $tickerPrices = $this->client->fetchTickerPrices($incidentId);
            $quoteCandidates = array_keys($codeToId);

            usort($quoteCandidates, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

            $fetchedAt = now();
            $rows = [];

            foreach ($tickerPrices as $ticker) {
                $pair = $this->detectPair($ticker['symbol'], $quoteCandidates, $codeToId);
                if ($pair === null) {
                    continue;
                }

                [$baseCode, $quoteCode] = $pair;
                $rate = (string) $ticker['price'];

                if (! is_numeric($rate) || (float) $rate <= 0) {
                    continue;
                }

                $rows[] = [
                    'base_currency_id' => $codeToId[$baseCode],
                    'quote_currency_id' => $codeToId[$quoteCode],
                    'rate' => $rate,
                    'fetched_at' => $fetchedAt,
                    'created_at' => $fetchedAt,
                    'updated_at' => $fetchedAt,
                ];
            }

            foreach (array_chunk($rows, 1000) as $chunk) {
                ExchangeRate::query()->insert($chunk);
            }

            return [
                'symbols_seen' => count($tickerPrices),
                'rows_inserted' => count($rows),
                'fetched_at' => $fetchedAt->toIso8601String(),
            ];
        } catch (Throwable $exception) {
            $errorCode = $exception instanceof BinanceApiException
                ? $exception->errorCode()
                : 'binance.sync.failed';

            $this->reportFailure(
                exception: $exception,
                incidentId: $incidentId,
                errorCode: $errorCode,
            );

            throw $exception;
        }
    }

    public function getCurrencyValue(
        string $fromCode,
        string $toCode,
        string|int|float $amount = '1',
        ?CarbonInterface $atTime = null,
    ): string {
        $from = strtoupper(trim($fromCode));
        $to = strtoupper(trim($toCode));

        if ($from === '' || $to === '') {
            throw new RuntimeException('rate_unavailable: currency code is empty.');
        }

        if (! is_numeric((string) $amount)) {
            throw new RuntimeException('rate_unavailable: amount must be numeric.');
        }

        if ($from === $to) {
            return $this->normalizeDecimal((float) $amount);
        }

        $rate = $this->getLatestRate($from, $to, $atTime);

        if ($rate === null) {
            throw new RuntimeException(sprintf('rate_unavailable: %s/%s', $from, $to));
        }

        $targetPrecision = (int) (Currency::query()->where('code', $to)->value('precision') ?? 8);
        $targetPrecision = max(0, min(12, $targetPrecision));

        $result = round(((float) $amount) * ((float) $rate), $targetPrecision);

        return $this->normalizeDecimal($result, $targetPrecision);
    }

    public function getLatestRate(string $fromCode, string $toCode, ?CarbonInterface $atTime = null): ?string
    {
        $from = strtoupper(trim($fromCode));
        $to = strtoupper(trim($toCode));

        $currencyMap = Currency::query()
            ->whereIn('code', [$from, $to])
            ->pluck('id', 'code')
            ->all();

        $fromId = $currencyMap[$from] ?? null;
        $toId = $currencyMap[$to] ?? null;

        if (! $fromId || ! $toId) {
            return null;
        }

        $direct = ExchangeRate::query()
            ->where('base_currency_id', $fromId)
            ->where('quote_currency_id', $toId)
            ->when($atTime !== null, fn ($query) => $query->where('fetched_at', '<=', $atTime))
            ->orderByDesc('fetched_at')
            ->orderByDesc('id')
            ->value('rate');

        if ($direct !== null) {
            return (string) $direct;
        }

        $inverse = ExchangeRate::query()
            ->where('base_currency_id', $toId)
            ->where('quote_currency_id', $fromId)
            ->when($atTime !== null, fn ($query) => $query->where('fetched_at', '<=', $atTime))
            ->orderByDesc('fetched_at')
            ->orderByDesc('id')
            ->value('rate');

        if ($inverse === null || (float) $inverse <= 0) {
            return null;
        }

        return $this->normalizeDecimal(1 / (float) $inverse);
    }

    /**
     * @return array{last_fetched_at: ?string, rates: array<int, array{base_currency: string, quote_currency: string, rate: string, fetched_at: string}>}
     */
    public function latestRatesPayload(): array
    {
        $latestIds = ExchangeRate::query()
            ->selectRaw('MAX(id) as id')
            ->groupBy('base_currency_id', 'quote_currency_id');

        $rates = ExchangeRate::query()
            ->with(['baseCurrency:id,code', 'quoteCurrency:id,code'])
            ->whereIn('id', $latestIds)
            ->orderByDesc('fetched_at')
            ->orderBy('id')
            ->get();

        $items = $rates
            ->map(static function (ExchangeRate $rate): array {
                return [
                    'base_currency' => strtoupper((string) $rate->baseCurrency?->code),
                    'quote_currency' => strtoupper((string) $rate->quoteCurrency?->code),
                    'rate' => (string) $rate->rate,
                    'fetched_at' => $rate->fetched_at?->toIso8601String() ?? now()->toIso8601String(),
                ];
            })
            ->filter(static fn (array $row): bool => $row['base_currency'] !== '' && $row['quote_currency'] !== '')
            ->values()
            ->all();

        $lastFetchedAt = ExchangeRate::query()->max('fetched_at');

        return [
            'last_fetched_at' => $lastFetchedAt ? Carbon::parse((string) $lastFetchedAt)->toIso8601String() : null,
            'rates' => $items,
        ];
    }

    /**
     * @param array<int, string> $quoteCandidates
     * @param array<string, int> $codeToId
     * @return array{0: string, 1: string}|null
     */
    private function detectPair(string $symbol, array $quoteCandidates, array $codeToId): ?array
    {
        foreach ($quoteCandidates as $quote) {
            if (! str_ends_with($symbol, $quote)) {
                continue;
            }

            $base = substr($symbol, 0, -strlen($quote));
            if ($base === '' || $base === $quote) {
                continue;
            }

            if (! array_key_exists($base, $codeToId)) {
                continue;
            }

            return [$base, $quote];
        }

        return null;
    }

    private function normalizeDecimal(float $value, int $precision = 12): string
    {
        $formatted = number_format($value, $precision, '.', '');

        return rtrim(rtrim($formatted, '0'), '.');
    }

    private function reportFailure(Throwable $exception, string $incidentId, string $errorCode): void
    {
        $context = [
            'incident_id' => $incidentId,
            'error_code' => $errorCode,
            'provider_name' => 'binance',
            'exception' => $exception->getMessage(),
            'source' => 'exchange_rate_sync',
        ];

        Log::error('binance.exchange_rates.sync_failed', $context);

        if (! app()->bound('sentry')) {
            return;
        }

        $sentry = app('sentry');

        if (! method_exists($sentry, 'withScope') || ! method_exists($sentry, 'captureException')) {
            return;
        }

        $sentry->withScope(static function ($scope) use ($context, $errorCode): void {
            if (method_exists($scope, 'setTag')) {
                $scope->setTag('domain', 'exchange_rates');
                $scope->setTag('provider', 'binance');
                $scope->setTag('error_code', $errorCode);
            }

            if (method_exists($scope, 'setContext')) {
                $scope->setContext('binance_sync', $context);
            }
        });

        $sentry->captureException($exception);
    }
}
