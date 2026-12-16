<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;
use Tests\Traits\ReadContracts;

class AdminExchangeRateSettingsTest extends TestCase
{
    use ReadContracts;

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

    #[Group('catalog-contract')]
    public function test_admin_can_read_latest_exchange_rates(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $headers = ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$admin->createToken('fixture')->plainTextToken];
        $read = fn () => $this->contractRead('GET', '/api/admin/settings/exchange-rates', server: $headers);
        $read()->assertOk()->assertExactJson(['data' => ['last_fetched_at' => null, 'rates' => []]]);

        $usd = Currency::factory()->create(['code' => 'USD']);
        $eur = Currency::factory()->create(['code' => 'EUR']);

        $newest = now()->startOfSecond();
        ExchangeRate::create(['base_currency_id' => $usd->id, 'quote_currency_id' => $eur->id,
            'rate' => '2.000000000000', 'fetched_at' => $newest]);
        ExchangeRate::query()->create([
            'base_currency_id' => $usd->id,
            'quote_currency_id' => $eur->id,
            'rate' => '0.910000000000',
            'fetched_at' => now()->subMinute(),
        ]);

        ExchangeRate::create(['base_currency_id' => $eur->id, 'quote_currency_id' => $usd->id,
            'rate' => '1.098901098901', 'fetched_at' => $newest->copy()->subMinutes(2)]);
        $response = $read();

        $response->assertOk()->assertJsonCount(2, 'data.rates')
            ->assertJsonPath('data.last_fetched_at', $newest->toIso8601String())
            ->assertJsonPath('data.rates.1.rate', '1.098901098901');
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
