<?php

namespace App\Services;

use App\Models\CpayCurrency;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CpayCurrencyService
{
    public function __construct(
        private readonly CpayApiClient $cpayApiClient,
    ) {
    }

    /**
     * @return Collection<int, CpayCurrency>
     */
    public function listForProvider(Provider $provider): Collection
    {
        $this->assertCpayProvider($provider);

        return CpayCurrency::query()
            ->orderBy('name')
            ->orderBy('title')
            ->orderBy('node_type')
            ->orderBy('cpay_currency_id')
            ->get();
    }

    /**
     * @return array{synced_count:int,deleted_count:int}
     */
    public function refreshForProvider(Provider $provider): array
    {
        $this->assertCpayProvider($provider);

        $providerConfig = $this->providerConfig($provider);
        $token = (string) ($this->cpayApiClient->authenticateAccount($providerConfig)['token'] ?? '');

        if ($token === '') {
            throw new RuntimeException('Failed to resolve CPAY account auth token.');
        }

        $currencies = $this->cpayApiClient->fetchAccountCurrencies($providerConfig, $token);
        $now = now();
        $payloads = [];
        $ids = [];

        foreach ($currencies as $currency) {
            $cpayCurrencyId = trim((string) ($currency['_id'] ?? ''));

            if ($cpayCurrencyId === '') {
                continue;
            }

            $ids[] = $cpayCurrencyId;
            $payloads[] = [
                'cpay_currency_id' => $cpayCurrencyId,
                'name' => $this->nullableString($currency['name'] ?? null),
                'title' => $this->nullableString($currency['title'] ?? null),
                'node_type' => $this->nullableString($currency['nodeType'] ?? null),
                'currency_type' => $this->nullableString($currency['currencyType'] ?? null),
                'main_currency_id' => $this->nullableString($currency['mainCurrency'] ?? null),
                'replenish_minimum_value' => $this->nullableDecimal($currency['replenishMinimumValue'] ?? null),
                'decimals' => is_numeric($currency['decimals'] ?? null) ? (int) $currency['decimals'] : null,
                'support_swap' => (bool) ($currency['supportSwap'] ?? false),
                'support_multisend' => (bool) ($currency['supportMultisend'] ?? false),
                'support_recurring_payment' => (bool) ($currency['supportRecurringPayment'] ?? false),
                'is_in_checkout' => (bool) ($currency['isInCheckout'] ?? false),
                'contract_address' => is_array($currency['contractAddress'] ?? null) ? $currency['contractAddress'] : null,
                'meta' => $currency,
                'last_synced_at' => $now,
                'updated_at' => $now,
                'created_at' => $now,
            ];
        }

        return DB::transaction(function () use ($provider, $payloads, $ids): array {
            foreach ($payloads as $payload) {
                $lookup = [
                    'cpay_currency_id' => $payload['cpay_currency_id'],
                ];

                unset($payload['cpay_currency_id']);

                CpayCurrency::query()->updateOrCreate($lookup, $payload);
            }

            $deleteQuery = CpayCurrency::query();

            if ($ids !== []) {
                $deleteQuery->whereNotIn('cpay_currency_id', $ids);
            }

            $deletedCount = $deleteQuery->delete();
            $this->syncRouteMappings($provider, $ids);

            return [
                'synced_count' => count($payloads),
                'deleted_count' => $deletedCount,
            ];
        });
    }

    private function assertCpayProvider(Provider $provider): void
    {
        if ($provider->slug !== 'cpay' || $provider->type !== Provider::TYPE_PAYMENT) {
            abort(404);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function providerConfig(Provider $provider): array
    {
        $config = is_array($provider->config) ? $provider->config : [];
        $cpay = Arr::get($config, 'cpay');

        if (! is_array($cpay)) {
            throw ValidationException::withMessages([
                'provider' => ['CPAY provider config is not configured.'],
            ]);
        }

        return $cpay;
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function nullableDecimal(mixed $value): ?string
    {
        $normalized = trim((string) $value);

        if ($normalized === '' || ! is_numeric($normalized)) {
            return null;
        }

        return $normalized;
    }

    /**
     * @param list<string> $ids
     */
    private function syncRouteMappings(Provider $provider, array $ids): void
    {
        $routes = ProviderCurrencyRoute::query()
            ->where('provider_id', $provider->id)
            ->with('currency')
            ->get();

        $currencies = CpayCurrency::query()
            ->whereIn('cpay_currency_id', $ids)
            ->get();

        $currencyById = $currencies->keyBy('cpay_currency_id');

        foreach ($routes as $route) {
            if ($route->cpay_currency_id !== null && $currencyById->has($route->cpay_currency_id)) {
                continue;
            }

            $matchedCurrencyId = $this->matchCurrencyIdForRoute($route, $currencies);

            if ($route->cpay_currency_id !== $matchedCurrencyId) {
                $route->forceFill([
                    'cpay_currency_id' => $matchedCurrencyId,
                ])->save();
            }
        }
    }

    /**
     * @param Collection<int, CpayCurrency> $currencies
     */
    private function matchCurrencyIdForRoute(ProviderCurrencyRoute $route, Collection $currencies): ?string
    {
        $routeCode = strtoupper(trim((string) $route->provider_currency_code));
        $routeNodeType = $this->canonicalizeNodeType((string) (($route->meta['cpay_node_type'] ?? null) ?: $route->network_code));

        $exactMatches = $currencies->filter(function (CpayCurrency $currency) use ($routeCode, $routeNodeType): bool {
            return strtoupper(trim((string) $currency->name)) === $routeCode
                && $this->canonicalizeNodeType((string) $currency->node_type) === $routeNodeType;
        })->values();

        if ($exactMatches->count() === 1) {
            return $exactMatches->first()?->cpay_currency_id;
        }

        return null;
    }

    private function canonicalizeNodeType(string $value): string
    {
        return match (strtoupper(trim($value))) {
            'BTC', 'BITCOIN' => 'btc',
            'ETH', 'ERC20', 'ETHEREUM' => 'eth',
            'TRON', 'TRX', 'TRC20' => 'tron',
            'BSC', 'BEP20', 'BINANCESMARTCHAIN' => 'bsc',
            default => strtolower(trim($value)),
        };
    }
}
