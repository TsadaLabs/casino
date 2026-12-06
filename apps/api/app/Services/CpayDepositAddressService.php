<?php

namespace App\Services;

use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use App\Models\Wallet;
use App\Models\WalletAddress;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CpayDepositAddressService
{
    public function __construct(
        private readonly CpayApiClient $cpayApiClient,
    ) {
    }

    public function getOrCreate(Wallet $wallet, ProviderCurrencyRoute $route): WalletAddress
    {
        $wallet->loadMissing('currency');
        $route->loadMissing('provider', 'currency');

        $this->assertSupported($wallet, $route);

        $existing = WalletAddress::query()
            ->where('wallet_id', $wallet->id)
            ->where('provider_id', $route->provider_id)
            ->where('provider_currency_route_id', $route->id)
            ->where('status', WalletAddress::STATUS_ACTIVE)
            ->where(function ($query): void {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->latest('id')
            ->first();

        if ($existing) {
            $existing->forceFill([
                'last_used_at' => now(),
            ])->save();

            return $existing->refresh();
        }

        $providerConfig = $this->providerConfig($route->provider);
        $auth = $this->cpayApiClient->authenticateAccount($providerConfig);
        $token = (string) $auth['token'];
        $currencies = $this->cpayApiClient->fetchAccountCurrencies($providerConfig, $token);
        $matchedCurrency = $this->resolveCurrency($route, $currencies);
        $walletResponse = $this->cpayApiClient->createClientWallet($providerConfig, $token, (string) $matchedCurrency['_id']);
        $walletData = is_array($walletResponse['data'] ?? null) ? $walletResponse['data'] : [];

        $address = trim((string) ($walletData['address'] ?? ''));
        $providerWalletId = trim((string) ($walletData['id'] ?? ''));

        if ($address === '' || $providerWalletId === '') {
            throw new RuntimeException('CPAY returned incomplete wallet data.');
        }

        return WalletAddress::query()->create([
            'wallet_id' => $wallet->id,
            'provider_id' => $route->provider_id,
            'provider_currency_route_id' => $route->id,
            'address' => $address,
            'reference' => $providerWalletId,
            'status' => WalletAddress::STATUS_ACTIVE,
            'is_default' => false,
            'last_used_at' => now(),
            'meta' => [
                'provider' => 'cpay',
                'cpay_wallet_id' => $providerWalletId,
                'cpay_passphrase' => $walletData['passphrase'] ?? null,
                'cpay_currency_id' => $matchedCurrency['_id'] ?? null,
                'cpay_currency_name' => $matchedCurrency['name'] ?? null,
                'cpay_currency_title' => $matchedCurrency['title'] ?? null,
                'cpay_node_type' => $matchedCurrency['nodeType'] ?? null,
            ],
        ]);
    }

    private function assertSupported(Wallet $wallet, ProviderCurrencyRoute $route): void
    {
        if ((int) $route->provider_id <= 0 || $route->provider?->slug !== 'cpay' || $route->provider?->type !== Provider::TYPE_PAYMENT) {
            throw ValidationException::withMessages([
                'provider_currency_route_id' => ['Selected route is not supported by this payment method.'],
            ]);
        }

        if (! $route->is_active || ! $route->provider?->is_active) {
            throw ValidationException::withMessages([
                'provider_currency_route_id' => ['Selected route is not active.'],
            ]);
        }

        if ((int) $wallet->currency_id !== (int) $route->currency_id) {
            throw ValidationException::withMessages([
                'provider_currency_route_id' => ['Selected route is not available for this wallet currency.'],
            ]);
        }

        if (! in_array($route->direction, [ProviderCurrencyRoute::DIRECTION_DEPOSIT, ProviderCurrencyRoute::DIRECTION_BOTH], true)) {
            throw ValidationException::withMessages([
                'provider_currency_route_id' => ['Selected route does not support deposits.'],
            ]);
        }
    }

    /**
     * @param list<array<string, mixed>> $currencies
     * @return array<string, mixed>
     */
    private function resolveCurrency(ProviderCurrencyRoute $route, array $currencies): array
    {
        $meta = is_array($route->meta) ? $route->meta : [];
        $configuredCurrencyId = trim((string) ($route->cpay_currency_id ?? ($meta['cpay_currency_id'] ?? '')));

        if ($configuredCurrencyId !== '') {
            foreach ($currencies as $currency) {
                if ((string) ($currency['_id'] ?? '') === $configuredCurrencyId) {
                    return $currency;
                }
            }
        }

        $expectedCode = strtoupper(trim((string) $route->provider_currency_code));
        $expectedNodeType = $this->canonicalizeNodeType((string) ($meta['cpay_node_type'] ?? $this->mapNodeType($route->network_code)));
        $codeCandidates = $this->codeCandidates($route);

        $matched = [];

        foreach ($currencies as $currency) {
            if (! is_array($currency)) {
                continue;
            }

            if (! $this->matchesAnyCurrencyCodeCandidate($currency, $codeCandidates)) {
                continue;
            }

            if ($expectedNodeType !== '') {
                $currencyNodeType = $this->canonicalizeNodeType((string) ($currency['nodeType'] ?? ''));

                if ($currencyNodeType !== $expectedNodeType) {
                    continue;
                }
            }

            $matched[] = $currency;
        }

        if (count($matched) === 1) {
            return $matched[0];
        }

        $fallbackByCode = [];

        foreach ($currencies as $currency) {
            if (! is_array($currency)) {
                continue;
            }

            if ($this->matchesAnyCurrencyCodeCandidate($currency, $codeCandidates)) {
                $fallbackByCode[] = $currency;
            }
        }

        if (count($fallbackByCode) === 1) {
            return $fallbackByCode[0];
        }

        throw ValidationException::withMessages([
            'provider_currency_route_id' => ['Unable to resolve a currency for the selected payment method.'],
        ]);
    }

    private function mapNodeType(?string $networkCode): string
    {
        return match (strtoupper(trim((string) $networkCode))) {
            'BTC' => 'btc',
            'ETH' => 'eth',
            'TRON', 'TRC20' => 'tron',
            'BSC', 'BEP20' => 'bsc',
            default => '',
        };
    }

    /**
     * @return list<string>
     */
    private function codeCandidates(ProviderCurrencyRoute $route): array
    {
        $meta = is_array($route->meta) ? $route->meta : [];
        $candidates = array_filter([
            (string) $route->provider_currency_code,
            (string) ($meta['currency_code'] ?? ''),
            (string) ($route->currency?->code ?? ''),
            (string) ($route->currency?->name ?? ''),
        ], static fn (mixed $value): bool => is_string($value) && trim($value) !== '');

        $normalized = [];

        foreach ($candidates as $candidate) {
            $normalizedValue = $this->normalizeToken($candidate);

            if ($normalizedValue !== '') {
                $normalized[] = $normalizedValue;
            }

            preg_match_all('/[A-Z0-9]{2,}/', strtoupper($candidate), $matches);

            foreach ($matches[0] ?? [] as $token) {
                $token = $this->normalizeToken($token);

                if ($token !== '') {
                    $normalized[] = $token;
                }
            }
        }

        return array_values(array_unique($normalized));
    }

    /**
     * @param array<string, mixed> $currency
     * @param list<string> $codeCandidates
     */
    private function matchesAnyCurrencyCodeCandidate(array $currency, array $codeCandidates): bool
    {
        $fields = array_filter([
            $currency['name'] ?? null,
            $currency['title'] ?? null,
            $currency['symbol'] ?? null,
            $currency['code'] ?? null,
            $currency['ticker'] ?? null,
        ], static fn (mixed $value): bool => is_string($value) && trim($value) !== '');

        $normalizedFields = [];
        $tokens = [];

        foreach ($fields as $field) {
            $normalizedField = $this->normalizeToken((string) $field);

            if ($normalizedField !== '') {
                $normalizedFields[] = $normalizedField;
            }

            preg_match_all('/[A-Z0-9]{2,}/', strtoupper((string) $field), $matches);

            foreach ($matches[0] ?? [] as $token) {
                $normalizedToken = $this->normalizeToken($token);

                if ($normalizedToken !== '') {
                    $tokens[] = $normalizedToken;
                }
            }
        }

        foreach ($codeCandidates as $candidate) {
            if (in_array($candidate, $normalizedFields, true) || in_array($candidate, $tokens, true)) {
                return true;
            }
        }

        return false;
    }

    private function canonicalizeNodeType(string $value): string
    {
        return match ($this->normalizeToken($value)) {
            'BTC', 'BITCOIN' => 'btc',
            'ETH', 'ERC20', 'ETHEREUM' => 'eth',
            'TRON', 'TRX', 'TRC20' => 'tron',
            'BSC', 'BEP20', 'BINANCESMARTCHAIN', 'BINANCESMARTCHAIN' => 'bsc',
            default => strtolower(trim($value)),
        };
    }

    private function normalizeToken(string $value): string
    {
        return preg_replace('/[^A-Z0-9]+/', '', strtoupper(trim($value))) ?? '';
    }

    private function providerConfig(?Provider $provider): array
    {
        $config = is_array($provider?->config) ? $provider->config : [];
        $cpay = Arr::get($config, 'cpay');

        if (! is_array($cpay)) {
            throw ValidationException::withMessages([
                'provider' => ['Payment method configuration is incomplete.'],
            ]);
        }

        return $cpay;
    }
}
