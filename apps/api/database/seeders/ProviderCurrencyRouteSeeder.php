<?php

namespace Database\Seeders;

use App\Models\Currency;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use Illuminate\Database\Seeder;

class ProviderCurrencyRouteSeeder extends Seeder
{
    public function run(): void
    {
        $dummy = Provider::query()->where('slug', 'dummy')->first();
        $cpay = Provider::query()->where('slug', 'cpay')->first();

        if ($dummy) {
            $usdt = Currency::query()->where('code', 'USDT')->first();

            if ($usdt) {
                ProviderCurrencyRoute::query()->updateOrCreate(
                    [
                        'provider_id' => $dummy->id,
                        'currency_id' => $usdt->id,
                        'provider_currency_code' => 'USDT',
                        'network_code' => 'INTERNAL',
                        'direction' => ProviderCurrencyRoute::DIRECTION_BOTH,
                    ],
                    [
                        'network_label' => 'Test route',
                        'is_active' => true,
                        'meta' => [
                            'provider' => 'dummy',
                            'currency_code' => 'USDT',
                        ],
                    ],
                );
            }
        }

        if (! $cpay) {
            return;
        }

        $routeDefinitions = [
            ['currency_code' => 'BTC', 'provider_currency_code' => 'BTC', 'network_code' => 'BTC', 'network_label' => 'Bitcoin'],
            ['currency_code' => 'ETH', 'provider_currency_code' => 'ETH', 'network_code' => 'ETH', 'network_label' => 'Ethereum'],
            ['currency_code' => 'BNB', 'provider_currency_code' => 'BNB', 'network_code' => 'BSC', 'network_label' => 'BNB Smart Chain'],
            ['currency_code' => 'USDT', 'provider_currency_code' => 'USDT', 'network_code' => 'TRON', 'network_label' => 'Tron (TRC20)'],
            ['currency_code' => 'USDT', 'provider_currency_code' => 'USDT', 'network_code' => 'ETH', 'network_label' => 'Ethereum (ERC20)'],
            ['currency_code' => 'USDT', 'provider_currency_code' => 'USDT', 'network_code' => 'BSC', 'network_label' => 'BNB Smart Chain (BEP20)'],
            ['currency_code' => 'USDC', 'provider_currency_code' => 'USDC', 'network_code' => 'ETH', 'network_label' => 'Ethereum (ERC20)'],
            ['currency_code' => 'USDC', 'provider_currency_code' => 'USDC', 'network_code' => 'BSC', 'network_label' => 'BNB Smart Chain (BEP20)'],
        ];

        foreach ($routeDefinitions as $definition) {
            $currency = Currency::query()->where('code', $definition['currency_code'])->first();

            if (! $currency) {
                continue;
            }

            ProviderCurrencyRoute::query()->updateOrCreate(
                [
                    'provider_id' => $cpay->id,
                    'currency_id' => $currency->id,
                    'provider_currency_code' => $definition['provider_currency_code'],
                    'network_code' => $definition['network_code'],
                    'direction' => ProviderCurrencyRoute::DIRECTION_BOTH,
                ],
                    [
                        'network_label' => $definition['network_label'],
                        'is_active' => true,
                        'meta' => [
                            'provider' => 'cpay',
                            'currency_code' => $definition['currency_code'],
                            'cpay_node_type' => match ($definition['network_code']) {
                                'BTC' => 'btc',
                                'ETH' => 'eth',
                                'TRON' => 'tron',
                                'BSC' => 'bsc',
                                default => null,
                            },
                        ],
                    ],
                );
            }
        }
}
