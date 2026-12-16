<?php

namespace Tests\Feature;

use App\Models\CpayCurrency;
use App\Models\Currency;
use App\Models\Provider;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;
use Tests\Traits\ReadContracts;

class AdminCpayCurrencyTest extends TestCase
{
    use ReadContracts;

    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        Sanctum::actingAs($admin);

        return $admin;
    }

    private function createCpayProvider(): Provider
    {
        return Provider::query()->create([
            'name' => 'CPAY',
            'slug' => 'cpay',
            'type' => Provider::TYPE_PAYMENT,
            'is_active' => true,
            'config' => [
                'cpay' => [
                    'base_url' => 'https://cpay.test',
                    'public_key' => 'public-key',
                    'private_key' => 'private-key',
                    'timeout' => 10,
                    'verify_ssl' => true,
                ],
            ],
        ]);
    }

    #[Group('catalog-contract')]
    public function test_admin_can_list_stored_cpay_currencies(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $headers = ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$admin->createToken('fixture')->plainTextToken];
        $read = fn () => $this->contractRead('GET', '/api/admin/providers/cpay/currencies', server: $headers);
        $read()->assertNotFound();
        $this->createCpayProvider();
        $read()->assertOk()->assertJsonCount(0, 'data');

        CpayCurrency::query()->create([
            'cpay_currency_id' => 'currency-btc',
            'name' => 'BTC',
            'title' => 'Bitcoin',
            'node_type' => 'btc',
            'currency_type' => 'currency',
            'replenish_minimum_value' => '0.00010000',
            'decimals' => 8,
            'support_swap' => true,
            'support_multisend' => false,
            'support_recurring_payment' => false,
            'is_in_checkout' => true,
            'last_synced_at' => now(),
        ]);

        $read()
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.cpay_currency_id', 'currency-btc')
            ->assertJsonPath('data.0.name', 'BTC')
            ->assertJsonPath('data.0.node_type', 'btc')
            ->assertJsonPath('data.0.replenish_minimum_value', '0.00010000')
            ->assertJsonMissingPath('data.0.meta');
    }

    public function test_admin_can_refresh_stored_cpay_currencies(): void
    {
        $this->actingAsAdmin();
        $provider = $this->createCpayProvider();
        $currency = Currency::factory()->create(['code' => 'BTC', 'name' => 'Bitcoin']);

        $route = \App\Models\ProviderCurrencyRoute::query()->create([
            'provider_id' => $provider->id,
            'currency_id' => $currency->id,
            'provider_currency_code' => 'BTC',
            'network_code' => 'BTC',
            'network_label' => 'Bitcoin',
            'direction' => \App\Models\ProviderCurrencyRoute::DIRECTION_BOTH,
            'is_active' => true,
        ]);

        CpayCurrency::query()->create([
            'cpay_currency_id' => 'stale-currency',
            'name' => 'OLD',
            'title' => 'Old Currency',
            'node_type' => 'old',
            'currency_type' => 'currency',
            'replenish_minimum_value' => '1.00000000',
            'decimals' => 8,
            'support_swap' => false,
            'support_multisend' => false,
            'support_recurring_payment' => false,
            'is_in_checkout' => false,
            'last_synced_at' => now()->subDay(),
        ]);

        Http::fake([
            'https://cpay.test/api/public/auth' => Http::response([
                'token' => 'account-token',
            ]),
            'https://cpay.test/api/public/currency*' => Http::response([
                'data' => [
                    'page' => 1,
                    'pages' => 1,
                    'countItems' => 2,
                    'currencies' => [
                        [
                            '_id' => 'currency-btc',
                            'name' => 'BTC',
                            'title' => 'Bitcoin',
                            'nodeType' => 'btc',
                            'currencyType' => 'currency',
                            'replenishMinimumValue' => 0.0001,
                            'decimals' => 8,
                            'supportSwap' => true,
                            'supportMultisend' => false,
                            'supportRecurringPayment' => false,
                            'isInCheckout' => true,
                        ],
                        [
                            '_id' => 'currency-usdt-eth',
                            'name' => 'USDT',
                            'title' => 'USDT (ERC-20)',
                            'nodeType' => 'eth',
                            'currencyType' => 'token',
                            'mainCurrency' => 'currency-eth',
                            'replenishMinimumValue' => 1,
                            'decimals' => 6,
                            'supportSwap' => true,
                            'supportMultisend' => true,
                            'supportRecurringPayment' => false,
                            'isInCheckout' => true,
                            'contractAddress' => [
                                'mainnet' => '0xdAC17F958D2ee523a2206206994597C13D831ec7',
                            ],
                        ],
                    ],
                ],
            ]),
        ]);

        $this->postJson('/api/admin/providers/cpay/currencies/refresh')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.summary.synced_count', 2)
            ->assertJsonPath('meta.summary.deleted_count', 1)
            ->assertJsonPath('data.0.cpay_currency_id', 'currency-btc');

        $this->assertDatabaseHas('cpay_currencies', [
            'cpay_currency_id' => 'currency-btc',
            'name' => 'BTC',
            'node_type' => 'btc',
            'currency_type' => 'currency',
        ]);

        $this->assertDatabaseHas('cpay_currencies', [
            'cpay_currency_id' => 'currency-usdt-eth',
            'name' => 'USDT',
            'node_type' => 'eth',
            'currency_type' => 'token',
        ]);

        $this->assertDatabaseMissing('cpay_currencies', [
            'cpay_currency_id' => 'stale-currency',
        ]);

        $this->assertDatabaseHas('provider_currency_routes', [
            'id' => $route->id,
            'cpay_currency_id' => 'currency-btc',
        ]);
    }
}
