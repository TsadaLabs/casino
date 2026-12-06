<?php

namespace Database\Seeders;

use App\Models\Currency;
use Illuminate\Database\Seeder;

class CurrencySeeder extends Seeder
{
    public function run(): void
    {
        $currencies = [
            [
                'code' => 'BTC',
                'name' => 'Bitcoin',
                'symbol' => '₿',
                'precision' => 8,
                'is_default' => false,
                'is_enabled' => true,
                'sort_order' => 1,
            ],
            [
                'code' => 'ETH',
                'name' => 'Ethereum',
                'symbol' => 'Ξ',
                'precision' => 8,
                'is_default' => false,
                'is_enabled' => true,
                'sort_order' => 2,
            ],
            [
                'code' => 'USDT',
                'name' => 'Tether (USDT)',
                'symbol' => '₮',
                'precision' => 2,
                'is_default' => true,
                'is_enabled' => true,
                'sort_order' => 3,
            ],
            [
                'code' => 'USDC',
                'name' => 'USD Coin (USDC)',
                'symbol' => '$',
                'precision' => 2,
                'is_default' => false,
                'is_enabled' => true,
                'sort_order' => 4,
            ],
            [
                'code' => 'BNB',
                'name' => 'BNB',
                'symbol' => null,
                'precision' => 8,
                'is_default' => false,
                'is_enabled' => true,
                'sort_order' => 5,
            ],
        ];

        foreach ($currencies as $currency) {
            Currency::query()->updateOrCreate(
                ['code' => $currency['code']],
                $currency,
            );
        }

        Currency::query()
            ->where('code', '!=', 'USDT')
            ->update(['is_default' => false]);

        Currency::query()
            ->where('code', 'USDT')
            ->update(['is_default' => true, 'is_enabled' => true]);
    }
}
