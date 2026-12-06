<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class GamingDbxApiClient
{
    /**
     * @return array<string, mixed>
     */
    public function fetchManifest(array $providerConfig, string $apiKey): array
    {
        return $this->get($providerConfig, $apiKey, '/manifest');
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchStudiosPage(array $providerConfig, string $apiKey, ?string $cursor = null, int $limit = 250): array
    {
        return $this->get($providerConfig, $apiKey, '/studios', $this->pageQuery($cursor, $limit));
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchGamesPage(array $providerConfig, string $apiKey, ?string $cursor = null, int $limit = 250): array
    {
        return $this->get($providerConfig, $apiKey, '/games', $this->pageQuery($cursor, $limit));
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchChangesPage(array $providerConfig, string $apiKey, string $cursor, int $limit = 250): array
    {
        $query = $this->pageQuery(null, $limit);
        $query['cursor'] = $cursor;

        return $this->get($providerConfig, $apiKey, '/changes', $query);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function get(array $providerConfig, string $apiKey, string $endpoint, array $query = []): array
    {
        $apiKey = trim($apiKey);
        $baseUrl = rtrim((string) Arr::get($providerConfig, 'base_url', ''), '/');
        $timeout = max(1, min(120, (int) Arr::get($providerConfig, 'timeout', 15)));
        $verifySsl = (bool) Arr::get($providerConfig, 'verify_ssl', true);

        if ($apiKey === '') {
            throw new RuntimeException('GamingDBX API key is not configured.');
        }

        if ($baseUrl === '' || filter_var($baseUrl, FILTER_VALIDATE_URL) === false) {
            throw new RuntimeException('GamingDBX base URL is not configured.');
        }

        $request = Http::baseUrl($baseUrl)
            ->acceptJson()
            ->withToken($apiKey)
            ->timeout($timeout)
            ->connectTimeout($timeout)
            ->retry(
                3,
                static function (int $attempt, mixed $exception): int {
                    if ($exception instanceof RequestException && $exception->response?->status() === 429) {
                        $retryAfter = (int) $exception->response->header('Retry-After', 0);

                        if ($retryAfter > 0) {
                            return min(30_000, $retryAfter * 1000);
                        }
                    }

                    return min(4000, 250 * (2 ** max(0, $attempt - 1)));
                },
                static function (Throwable $exception, PendingRequest $request): bool {
                    if ($exception instanceof ConnectionException) {
                        return true;
                    }

                    if (! $exception instanceof RequestException) {
                        return false;
                    }

                    $status = $exception->response?->status() ?? 0;

                    return $status === 429 || $status >= 500;
                },
                false,
            );

        if (! $verifySsl) {
            $request = $request->withoutVerifying();
        }

        $response = $request->get($endpoint, $query);

        if ($response->failed()) {
            Log::warning('gamingdbx.api_request_failed', [
                'endpoint' => $endpoint,
                'base_url' => $baseUrl,
                'status' => $response->status(),
                'response' => mb_substr($response->body(), 0, 2000),
            ]);

            $message = match ($response->status()) {
                401 => 'GamingDBX API key is invalid, expired, or revoked.',
                429 => 'GamingDBX API rate limit was exceeded.',
                default => sprintf('GamingDBX request failed. endpoint=%s status=%d', $endpoint, $response->status()),
            };

            throw new RuntimeException($message);
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            throw new RuntimeException(sprintf('GamingDBX returned invalid JSON for %s.', $endpoint));
        }

        return $payload;
    }

    /**
     * @return array<string, int|string>
     */
    private function pageQuery(?string $cursor, int $limit): array
    {
        $query = [
            'limit' => max(1, min(250, $limit)),
        ];

        if ($cursor !== null && trim($cursor) !== '') {
            $query['cursor'] = $cursor;
        }

        return $query;
    }
}
