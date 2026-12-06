<?php

namespace App\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class SlotegratorApiClient
{
    private const SELF_VALIDATE_TIMEOUT_SECONDS = 300;

    public function fetchGamesPage(array $providerConfig, int $page, int $perPage = 50): array
    {
        $baseUrl = rtrim((string) Arr::get($providerConfig, 'base_url', ''), '/');
        $merchantId = (string) Arr::get($providerConfig, 'merchant_id', '');
        $merchantKey = (string) Arr::get($providerConfig, 'merchant_key', '');
        $timeout = max(1, (int) Arr::get($providerConfig, 'timeout', 10));
        $verifySsl = (bool) Arr::get($providerConfig, 'verify_ssl', true);

        if ($merchantId === '' || $merchantKey === '') {
            throw new RuntimeException('Slotegrator credentials are not configured: merchant_id or merchant_key is missing.');
        }

        $request = Http::baseUrl($baseUrl)
            ->acceptJson()
            ->timeout($timeout)
            ->connectTimeout($timeout)
            ->retry(3, 300, null, false);

        if (! $verifySsl) {
            $request = $request->withoutVerifying();
        }

        $query = [
            'page' => $page,
            'expand' => 'tags,parameters,images,related_games',
        ];

        $authorizationHeaders = [
            'X-Merchant-Id' => $merchantId,
            'X-Timestamp' => (string) time(),
            'X-Nonce' => md5(Str::uuid()->toString()),
        ];

        $headers = array_merge($authorizationHeaders, [
            'X-Sign' => $this->signature($authorizationHeaders, $query, $merchantKey),
        ]);

        $request = $request->withHeaders($headers);

        $safeQueryForLog = $query;

        $safeHeadersForLog = $headers;

        if (array_key_exists('X-Merchant-Id', $safeHeadersForLog)) {
            $safeHeadersForLog['X-Merchant-Id'] = '***';
        }

        if (array_key_exists('X-Sign', $safeHeadersForLog)) {
            $safeHeadersForLog['X-Sign'] = '***';
        }

        $response = $request->get('/games', $query);

        if ($response->failed()) {
            $safeResponse = mb_substr($response->body(), 0, 2000);

            Log::error('Slotegrator games request failed', [
                'endpoint' => '/games',
                'base_url' => $baseUrl,
                'status' => $response->status(),
                'query' => $safeQueryForLog,
                'headers' => $safeHeadersForLog,
                'response' => $safeResponse,
            ]);

            throw new RuntimeException(sprintf(
                'Slotegrator /games request failed. status=%d, query=%s, headers=%s, response=%s',
                $response->status(),
                json_encode($safeQueryForLog, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                json_encode($safeHeadersForLog, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                $safeResponse,
            ));
        }

        return $response->json();
    }

    public function fetchGameTagsPage(array $providerConfig, int $page, int $perPage = 50): array
    {
        $baseUrl = rtrim((string) Arr::get($providerConfig, 'base_url', ''), '/');
        $merchantId = (string) Arr::get($providerConfig, 'merchant_id', '');
        $merchantKey = (string) Arr::get($providerConfig, 'merchant_key', '');
        $timeout = max(1, (int) Arr::get($providerConfig, 'timeout', 10));
        $verifySsl = (bool) Arr::get($providerConfig, 'verify_ssl', true);

        if ($merchantId === '' || $merchantKey === '') {
            throw new RuntimeException('Slotegrator credentials are not configured: merchant_id or merchant_key is missing.');
        }

        $request = Http::baseUrl($baseUrl)
            ->acceptJson()
            ->timeout($timeout)
            ->connectTimeout($timeout)
            ->retry(3, 300, null, false);

        if (! $verifySsl) {
            $request = $request->withoutVerifying();
        }

        $query = [
            'page' => $page,
            'expand' => 'category',
        ];

        $authorizationHeaders = [
            'X-Merchant-Id' => $merchantId,
            'X-Timestamp' => (string) time(),
            'X-Nonce' => md5(Str::uuid()->toString()),
        ];

        $headers = array_merge($authorizationHeaders, [
            'X-Sign' => $this->signature($authorizationHeaders, $query, $merchantKey),
        ]);

        $request = $request->withHeaders($headers);

        $safeQueryForLog = $query;

        $safeHeadersForLog = $headers;

        if (array_key_exists('X-Merchant-Id', $safeHeadersForLog)) {
            $safeHeadersForLog['X-Merchant-Id'] = '***';
        }

        if (array_key_exists('X-Sign', $safeHeadersForLog)) {
            $safeHeadersForLog['X-Sign'] = '***';
        }

        $response = $request->get('/game-tags', $query);

        if ($response->failed()) {
            $safeResponse = mb_substr($response->body(), 0, 2000);

            Log::error('Slotegrator game-tags request failed', [
                'endpoint' => '/game-tags',
                'base_url' => $baseUrl,
                'status' => $response->status(),
                'query' => $safeQueryForLog,
                'headers' => $safeHeadersForLog,
                'response' => $safeResponse,
            ]);

            throw new RuntimeException(sprintf(
                'Slotegrator /game-tags request failed. status=%d, query=%s, headers=%s, response=%s',
                $response->status(),
                json_encode($safeQueryForLog, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                json_encode($safeHeadersForLog, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                $safeResponse,
            ));
        }

        return $response->json();
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function initGame(array $providerConfig, array $payload): array
    {
        return $this->signedPost($providerConfig, '/games/init', $payload);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function initDemoGame(array $providerConfig, array $payload): array
    {
        return $this->signedPost($providerConfig, '/games/init-demo', $payload);
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function fetchLobby(array $providerConfig, array $query): array
    {
        return $this->signedGet($providerConfig, '/games/lobby', $query);
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchLimits(array $providerConfig): array
    {
        return $this->signedGet($providerConfig, '/limits', []);
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchFreespinLimits(array $providerConfig): array
    {
        return $this->signedGet($providerConfig, '/limits/freespin', []);
    }

    /**
     * @return array<string, mixed>
     */
    public function selfValidate(array $providerConfig): array
    {
        return $this->signedPost($providerConfig, '/self-validate', [], timeoutOverride: self::SELF_VALIDATE_TIMEOUT_SECONDS);
    }

    /**
     * @param array<string, mixed> $requestParameters
     * @return array<string, mixed>
     */
    private function signedGet(array $providerConfig, string $endpoint, array $requestParameters): array
    {
        [$request, $baseUrl, $merchantKey, $authorizationHeaders] = $this->buildAuthorizedRequest($providerConfig);

        $headers = array_merge($authorizationHeaders, [
            'X-Sign' => $this->signature($authorizationHeaders, $requestParameters, $merchantKey),
        ]);

        $response = $request
            ->withHeaders($headers)
            ->get($endpoint, $requestParameters);

        return $this->handleResponse($response, $endpoint, $baseUrl, $requestParameters, $headers);
    }

    /**
     * @param array<string, mixed> $requestParameters
     * @return array<string, mixed>
     */
    private function signedPost(array $providerConfig, string $endpoint, array $requestParameters, ?int $timeoutOverride = null): array
    {
        [$request, $baseUrl, $merchantKey, $authorizationHeaders] = $this->buildAuthorizedRequest($providerConfig, $timeoutOverride);

        $headers = array_merge($authorizationHeaders, [
            'X-Sign' => $this->signature($authorizationHeaders, $requestParameters, $merchantKey),
        ]);

        $response = $request
            ->withHeaders($headers)
            ->asForm()
            ->post($endpoint, $requestParameters);

        return $this->handleResponse($response, $endpoint, $baseUrl, $requestParameters, $headers);
    }

    /**
     * @return array{0: \Illuminate\Http\Client\PendingRequest, 1: string, 2: string, 3: array<string, string>}
     */
    private function buildAuthorizedRequest(array $providerConfig, ?int $timeoutOverride = null): array
    {
        $baseUrl = rtrim((string) Arr::get($providerConfig, 'base_url', ''), '/');
        $merchantId = (string) Arr::get($providerConfig, 'merchant_id', '');
        $merchantKey = (string) Arr::get($providerConfig, 'merchant_key', '');
        $timeout = $timeoutOverride !== null
            ? max(1, $timeoutOverride)
            : max(1, (int) Arr::get($providerConfig, 'timeout', 10));
        $verifySsl = (bool) Arr::get($providerConfig, 'verify_ssl', true);

        if ($merchantId === '' || $merchantKey === '') {
            throw new RuntimeException('Slotegrator credentials are not configured: merchant_id or merchant_key is missing.');
        }

        $request = Http::baseUrl($baseUrl)
            ->acceptJson()
            ->timeout($timeout)
            ->connectTimeout($timeout)
            ->retry(3, 300, null, false);

        if (! $verifySsl) {
            $request = $request->withoutVerifying();
        }

        $authorizationHeaders = [
            'X-Merchant-Id' => $merchantId,
            'X-Timestamp' => (string) time(),
            'X-Nonce' => md5(Str::uuid()->toString()),
        ];

        return [$request, $baseUrl, $merchantKey, $authorizationHeaders];
    }

    /**
     * @param array<string, mixed> $requestParameters
     * @param array<string, string> $headers
     * @return array<string, mixed>
     */
    private function handleResponse(mixed $response, string $endpoint, string $baseUrl, array $requestParameters, array $headers): array
    {
        $safeHeadersForLog = $headers;

        if (array_key_exists('X-Merchant-Id', $safeHeadersForLog)) {
            $safeHeadersForLog['X-Merchant-Id'] = '***';
        }

        if (array_key_exists('X-Sign', $safeHeadersForLog)) {
            $safeHeadersForLog['X-Sign'] = '***';
        }

        if ($response->failed()) {
            $safeResponse = mb_substr($response->body(), 0, 2000);

            Log::error('Slotegrator request failed', [
                'endpoint' => $endpoint,
                'base_url' => $baseUrl,
                'status' => $response->status(),
                'request' => $requestParameters,
                'headers' => $safeHeadersForLog,
                'response' => $safeResponse,
            ]);

            throw new RuntimeException(sprintf(
                'Slotegrator %s request failed. status=%d, request=%s, headers=%s, response=%s',
                $endpoint,
                $response->status(),
                json_encode($requestParameters, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                json_encode($safeHeadersForLog, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                $safeResponse,
            ));
        }

        /** @var array<string, mixed> $json */
        $json = $response->json();

        return $json;
    }

    /**
     * @param array<string, string> $authorizationHeaders
     * @param array<string, mixed> $requestParameters
     */
    private function signature(array $authorizationHeaders, array $requestParameters, string $merchantKey): string
    {
        $mergedParams = array_merge($requestParameters, $authorizationHeaders);

        ksort($mergedParams);

        return hash_hmac('sha1', http_build_query($mergedParams), $merchantKey);
    }
}
