<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CpayApiClient
{
    /**
     * @return array<string, mixed>
     */
    public function authenticateAccount(array $providerConfig): array
    {
        $response = $this->baseRequest($providerConfig)
            ->post('/api/public/auth', [
                'publicKey' => (string) Arr::get($providerConfig, 'public_key', ''),
                'privateKey' => (string) Arr::get($providerConfig, 'private_key', ''),
            ]);

        if ($response->failed()) {
            throw new RuntimeException($this->errorMessageFromResponse($response, 'Failed to authenticate with CPAY account.'));
        }

        $payload = $response->json();

        if (! is_array($payload) || ! is_string($payload['token'] ?? null) || trim((string) $payload['token']) === '') {
            throw new RuntimeException('CPAY auth response did not contain a valid token.');
        }

        return $payload;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchAccountCurrencies(array $providerConfig, string $token): array
    {
        $page = 1;
        $pages = 1;
        $currencies = [];

        do {
        $response = $this->authorizedRequest($providerConfig, $token)
            ->get('/api/public/currency', [
                'page' => $page,
                'limit' => 200,
            ]);

            if ($response->failed()) {
                throw new RuntimeException($this->errorMessageFromResponse($response, 'Failed to fetch CPAY account currencies.'));
            }

            $payload = $response->json();
            $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
            $items = is_array($data['currencies'] ?? null) ? $data['currencies'] : [];

            foreach ($items as $item) {
                if (is_array($item)) {
                    $currencies[] = $item;
                }
            }

            $pages = max(1, (int) ($data['pages'] ?? 1));
            $page++;
        } while ($page <= $pages);

        return $currencies;
    }

    /**
     * @return array<string, mixed>
     */
    public function createClientWallet(array $providerConfig, string $token, string $currencyId): array
    {
        return $this->createWallet($providerConfig, $token, $currencyId, 'user', false);
    }

    /**
     * @return array<string, mixed>
     */
    public function createMerchantWallet(array $providerConfig, string $token, string $currencyId, bool $setMain = true): array
    {
        return $this->createWallet($providerConfig, $token, $currencyId, 'merchant', $setMain);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createWalletWithOptions(array $providerConfig, string $token, string $currencyId, array $payload): array
    {
        $response = $this->authorizedRequest($providerConfig, $token)
            ->post('/api/public/wallet/'.$currencyId, $payload);

        if ($response->failed()) {
            $typeWallet = trim((string) ($payload['typeWallet'] ?? 'wallet'));

            throw new RuntimeException($this->errorMessageFromResponse($response, sprintf('Failed to create CPAY %s wallet.', $typeWallet)));
        }

        $body = $response->json();

        if (! is_array($body['data'] ?? null)) {
            throw new RuntimeException('CPAY wallet create response did not contain wallet data.');
        }

        return $body;
    }

    /**
     * @return array<string, mixed>
     */
    public function authenticateWallet(array $providerConfig, string $walletId, string $passphrase): array
    {
        $response = $this->baseRequest($providerConfig)
            ->post('/api/public/auth', [
                'walletId' => $walletId,
                'passphrase' => $passphrase,
                'publicKey' => (string) Arr::get($providerConfig, 'public_key', ''),
                'privateKey' => (string) Arr::get($providerConfig, 'private_key', ''),
        ]);

        if ($response->failed()) {
            throw new RuntimeException($this->errorMessageFromResponse($response, 'Failed to authenticate with CPAY wallet.'));
        }

        $payload = $response->json();

        if (! is_array($payload) || ! is_string($payload['token'] ?? null) || trim((string) $payload['token']) === '') {
            throw new RuntimeException('CPAY wallet auth response did not contain a valid token.');
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchWallet(array $providerConfig, string $token): array
    {
        $response = $this->authorizedRequest($providerConfig, $token)
            ->get('/api/public/wallet');

        if ($response->failed()) {
            throw new RuntimeException($this->errorMessageFromResponse($response, 'Failed to fetch CPAY wallet.'));
        }

        $payload = $response->json();

        if (! is_array($payload['data'] ?? null)) {
            throw new RuntimeException('CPAY wallet response did not contain wallet data.');
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function withdrawFromWallet(array $providerConfig, string $token, string $idempotencyKey, array $payload): array
    {
        $response = $this->authorizedRequest($providerConfig, $token)
            ->withHeaders([
                'Idempotency-Key' => $idempotencyKey,
            ])
            ->post('/api/public/withdrawal', $payload);

        if ($response->failed()) {
            throw new RuntimeException($this->errorMessageFromResponse($response, 'Failed to create CPAY withdrawal.'));
        }

        $body = $response->json();

        if (! is_array($body)) {
            throw new RuntimeException('CPAY withdrawal response has invalid format.');
        }

        return $body;
    }

    private function baseRequest(array $providerConfig): PendingRequest
    {
        $baseUrl = rtrim((string) Arr::get($providerConfig, 'base_url', ''), '/');
        $timeout = max(1, (int) Arr::get($providerConfig, 'timeout', 10));
        $verifySsl = (bool) Arr::get($providerConfig, 'verify_ssl', true);

        if ($baseUrl === '') {
            throw new RuntimeException('CPAY base_url is not configured.');
        }

        if (trim((string) Arr::get($providerConfig, 'public_key', '')) === '' || trim((string) Arr::get($providerConfig, 'private_key', '')) === '') {
            throw new RuntimeException('CPAY credentials are not configured.');
        }

        $request = Http::baseUrl($baseUrl)
            ->acceptJson()
            ->asJson()
            ->timeout($timeout)
            ->connectTimeout($timeout)
            ->retry(2, 250, null, false);

        if (! $verifySsl) {
            $request = $request->withoutVerifying();
        }

        return $request;
    }

    private function authorizedRequest(array $providerConfig, string $token): PendingRequest
    {
        return $this->baseRequest($providerConfig)
            ->withToken($token);
    }

    /**
     * @return array<string, mixed>
     */
    private function createWallet(array $providerConfig, string $token, string $currencyId, string $typeWallet, bool $setMain): array
    {
        return $this->createWalletWithOptions($providerConfig, $token, $currencyId, [
            'typeWallet' => $typeWallet,
            'setMain' => $setMain,
        ]);
    }

    private function errorMessageFromResponse(\Illuminate\Http\Client\Response $response, string $fallback): string
    {
        $payload = $response->json();
        $message = '';

        if (is_array($payload)) {
            $message = trim((string) Arr::get($payload, 'data.message', ''));

            if ($message === '') {
                $message = trim((string) Arr::get($payload, 'message', ''));
            }

            if ($message === '') {
                $message = trim((string) Arr::get($payload, 'error.message', ''));
            }
        }

        if ($message === '') {
            $message = trim($response->body());
        }

        if ($message === '') {
            return $fallback;
        }

        return sprintf('%s (%s)', $fallback, $message);
    }
}
