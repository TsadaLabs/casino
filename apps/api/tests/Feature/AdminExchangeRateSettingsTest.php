<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class AdminExchangeRateSettingsTest extends TestCase
{
    use RefreshAllDatabases;

    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);

        return $admin;
    }

    public function test_guest_cannot_access_exchange_rates_settings(): void
    {
        $response = $this->getJson('/api/admin/settings/exchange-rates');

        $response->assertUnauthorized();
    }

    public function test_non_admin_cannot_access_exchange_rates_settings(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        Sanctum::actingAs($player);

        $response = $this->getJson('/api/admin/settings/exchange-rates');

        $response->assertForbidden();
    }

    public function test_admin_can_read_latest_exchange_rates(): void
    {
        $this->actingAsAdmin();

        $usd = Currency::factory()->create(['code' => 'USD']);
        $eur = Currency::factory()->create(['code' => 'EUR']);

        ExchangeRate::query()->create([
            'base_currency_id' => $usd->id,
            'quote_currency_id' => $eur->id,
            'rate' => '0.910000000000',
            'fetched_at' => now()->subMinute(),
        ]);

        $response = $this->getJson('/api/admin/settings/exchange-rates');

        $response->assertOk();
        $response->assertJsonPath('data.rates.0.base_currency', 'USD');
        $response->assertJsonPath('data.rates.0.quote_currency', 'EUR');
        $response->assertJsonPath('data.rates.0.rate', '0.910000000000');
        $response->assertJsonStructure([
            'data' => [
                'last_fetched_at',
                'rates' => [
                    ['base_currency', 'quote_currency', 'rate', 'fetched_at'],
                ],
            ],
        ]);
    }

    public function test_admin_can_sync_exchange_rates_manually(): void
    {
        $this->actingAsAdmin();

        Currency::factory()->create(['code' => 'BTC']);
        Currency::factory()->create(['code' => 'USDT']);

        Http::fake([
            'https://api.binance.com/api/v3/ticker/price' => Http::response([
                ['symbol' => 'BTCUSDT', 'price' => '61234.55000000'],
            ], 200),
        ]);

        $response = $this->postJson('/api/admin/settings/exchange-rates/sync');

        $response->assertOk();
        $response->assertJsonPath('data.stats.rows_inserted', 1);
        $response->assertJsonPath('data.latest.rates.0.base_currency', 'BTC');
        $response->assertJsonPath('data.latest.rates.0.quote_currency', 'USDT');
        $this->assertDatabaseCount('exchange_rates', 1);
    }
}
