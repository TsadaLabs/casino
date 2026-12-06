<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Services\ExchangeRateService;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class ExchangeRateServiceTest extends TestCase
{
    use RefreshAllDatabases;

    public function test_sync_saves_only_pairs_for_supported_currencies(): void
    {
        $btc = Currency::factory()->create(['code' => 'BTC']);
        $usdt = Currency::factory()->create(['code' => 'USDT']);
        $eth = Currency::factory()->create(['code' => 'ETH']);

        Http::fake([
            'https://api.binance.com/api/v3/ticker/price' => Http::response([
                ['symbol' => 'BTCUSDT', 'price' => '60000.00000000'],
                ['symbol' => 'ETHBTC', 'price' => '0.05000000'],
                ['symbol' => 'DOGEUSDT', 'price' => '0.20000000'],
            ], 200),
        ]);

        $stats = app(ExchangeRateService::class)->syncFromBinance();

        $this->assertSame(3, $stats['symbols_seen']);
        $this->assertSame(2, $stats['rows_inserted']);

        $this->assertDatabaseCount('exchange_rates', 2);
        $this->assertDatabaseHas('exchange_rates', [
            'base_currency_id' => $btc->id,
            'quote_currency_id' => $usdt->id,
            'rate' => '60000.000000000000',
        ]);
        $this->assertDatabaseHas('exchange_rates', [
            'base_currency_id' => $eth->id,
            'quote_currency_id' => $btc->id,
            'rate' => '0.050000000000',
        ]);
    }

    public function test_get_currency_value_supports_direct_and_inverse_rate(): void
    {
        $usd = Currency::factory()->create(['code' => 'USD']);
        $eur = Currency::factory()->create(['code' => 'EUR']);

        ExchangeRate::query()->create([
            'base_currency_id' => $usd->id,
            'quote_currency_id' => $eur->id,
            'rate' => '0.900000000000',
            'fetched_at' => now()->subDay(),
        ]);

        $service = app(ExchangeRateService::class);

        $direct = $service->getCurrencyValue('USD', 'EUR', 100);
        $inverse = $service->getCurrencyValue('EUR', 'USD', 90);

        $this->assertSame(90.0, (float) $direct);
        $this->assertSame(100.0, (float) $inverse);
    }

    public function test_get_currency_value_throws_when_rate_is_missing(): void
    {
        Currency::factory()->create(['code' => 'USD']);
        Currency::factory()->create(['code' => 'EUR']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('rate_unavailable');

        app(ExchangeRateService::class)->getCurrencyValue('USD', 'EUR', 1);
    }
}
