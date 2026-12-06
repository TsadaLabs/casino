<?php

namespace App\Services;

use App\Exceptions\BinanceApiException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Throwable;

class BinanceExchangeRateClient
{
    /**
     * @return array<int, array{symbol: string, price: string}>
     */
    public function fetchTickerPrices(string $incidentId): array
    {
        $baseUrl = rtrim((string) config('services.binance.base_url', 'https://api.binance.com'), '/');
        $timeout = max(1, (int) config('services.binance.timeout', 10));
        $verifySsl = (bool) config('services.binance.verify_ssl', true);

        $request = Http::baseUrl($baseUrl)
            ->acceptJson()
            ->timeout($timeout)
            ->connectTimeout($timeout)
            ->retry(3, 300, null, false);

        if (! $verifySsl) {
            $request = $request->withoutVerifying();
        }

        try {
            $response = $request->get('/api/v3/ticker/price');
        } catch (Throwable $exception) {
            throw new BinanceApiException(
                message: 'Binance request failed: '.$exception->getMessage(),
                errorCode: 'binance.api.timeout',
                incidentId: $incidentId,
            );
        }

        if ($response->failed()) {
            $status = $response->status();
            $errorCode = match (true) {
                $status === 401 || $status === 403 => 'binance.api.unauthorized',
                $status === 404 => 'binance.api.not_found',
                $status === 429 => 'binance.api.rate_limit',
                $status >= 500 => 'binance.api.server_error',
                default => 'binance.api.failed',
            };

            throw new BinanceApiException(
                message: sprintf('Binance request failed. status=%d, response=%s', $status, mb_substr($response->body(), 0, 2000)),
                errorCode: $errorCode,
                incidentId: $incidentId,
            );
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            throw new BinanceApiException(
                message: 'Binance response parsing failed: payload is not an array.',
                errorCode: 'binance.api.parse_error',
                incidentId: $incidentId,
            );
        }

        $result = [];

        foreach ($payload as $row) {
            if (! is_array($row)) {
                continue;
            }

            $symbol = strtoupper((string) Arr::get($row, 'symbol', ''));
            $price = (string) Arr::get($row, 'price', '');

            if ($symbol === '' || $price === '' || ! is_numeric($price)) {
                continue;
            }

            $result[] = [
                'symbol' => $symbol,
                'price' => $price,
            ];
        }

        return $result;
    }
}
