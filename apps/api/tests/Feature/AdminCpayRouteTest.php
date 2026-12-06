<?php

namespace Tests\Feature;

use App\Models\CpayCurrency;
use App\Models\Currency;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class AdminCpayRouteTest extends TestCase
{
    use RefreshAllDatabases;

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
                    'base_url' => null,
                    'public_key' => null,
                    'private_key' => null,
                    'callback_url' => null,
                    'timeout' => 10,
                    'verify_ssl' => true,
                ],
            ],
        ]);
    }

    public function test_guest_cannot_access_cpay_routes_endpoints(): void
    {
        $this->getJson('/api/admin/currency-routes?provider_slug=cpay')->assertUnauthorized();
    }

    public function test_non_admin_cannot_access_cpay_routes_endpoints(): void
    {
        $user = User::factory()->create(['role' => 'player']);
        Sanctum::actingAs($user);

        $this->getJson('/api/admin/currency-routes?provider_slug=cpay')->assertForbidden();
    }

    public function test_admin_can_list_cpay_routes(): void
    {
        $this->actingAsAdmin();
        $provider = $this->createCpayProvider();
        $currency = Currency::factory()->create(['code' => 'USDT']);
        CpayCurrency::query()->create([
            'cpay_currency_id' => 'cpay-usdt-tron',
            'name' => 'USDT',
            'title' => 'Tether USD',
            'node_type' => 'tron',
            'currency_type' => 'token',
            'last_synced_at' => now(),
        ]);

        ProviderCurrencyRoute::query()->create([
            'provider_id' => $provider->id,
            'currency_id' => $currency->id,
            'provider_currency_code' => 'USDT',
            'cpay_currency_id' => 'cpay-usdt-tron',
            'network_code' => 'TRON',
            'network_label' => 'Tron (TRC20)',
            'direction' => ProviderCurrencyRoute::DIRECTION_BOTH,
            'is_active' => true,
        ]);

        $this->getJson('/api/admin/currency-routes?provider_slug=cpay')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.currency.code', 'USDT')
            ->assertJsonPath('data.0.network_code', 'TRON')
            ->assertJsonPath('data.0.provider.slug', 'cpay')
            ->assertJsonPath('data.0.cpay_currency_id', 'cpay-usdt-tron')
            ->assertJsonPath('data.0.cpay_currency.name', 'USDT');
    }

    public function test_admin_can_create_update_and_delete_cpay_route(): void
    {
        $this->actingAsAdmin();
        $provider = $this->createCpayProvider();
        $currency = Currency::factory()->create(['code' => 'USDC']);
        CpayCurrency::query()->create([
            'cpay_currency_id' => 'cpay-usdc-eth',
            'name' => 'USDC',
            'title' => 'USD Coin',
            'node_type' => 'eth',
            'currency_type' => 'token',
            'last_synced_at' => now(),
        ]);

        $createResponse = $this->postJson('/api/admin/currency-routes', [
            'provider_slug' => 'cpay',
            'currency_id' => $currency->id,
            'provider_currency_code' => 'usdc',
            'cpay_currency_id' => 'cpay-usdc-eth',
            'network_code' => 'eth',
            'network_label' => 'Ethereum (ERC20)',
            'direction' => ProviderCurrencyRoute::DIRECTION_BOTH,
            'is_active' => true,
            'meta' => [
                'source' => 'manual',
            ],
        ]);

        $createResponse->assertCreated();
        $routeId = $createResponse->json('data.id');

        $this->assertDatabaseHas('provider_currency_routes', [
            'id' => $routeId,
            'provider_id' => $provider->id,
            'currency_id' => $currency->id,
            'provider_currency_code' => 'USDC',
            'cpay_currency_id' => 'cpay-usdc-eth',
            'network_code' => 'ETH',
        ]);

        $updateResponse = $this->putJson('/api/admin/currency-routes/'.$routeId, [
            'cpay_currency_id' => 'cpay-usdc-eth',
            'network_code' => 'tron',
            'network_label' => 'Tron (TRC20)',
            'is_active' => false,
        ]);

        $updateResponse->assertOk();
        $updateResponse->assertJsonPath('data.network_code', 'TRON');
        $updateResponse->assertJsonPath('data.is_active', false);

        $this->deleteJson('/api/admin/currency-routes/'.$routeId)->assertNoContent();
        $this->assertDatabaseMissing('provider_currency_routes', ['id' => $routeId]);
    }

    public function test_admin_can_list_admin_currencies_for_cpay_mapping(): void
    {
        $this->actingAsAdmin();
        $this->createCpayProvider();

        Currency::factory()->create(['code' => 'BTC', 'is_enabled' => true, 'sort_order' => 1]);
        Currency::factory()->create(['code' => 'ETH', 'is_enabled' => false, 'sort_order' => 2]);

        $this->getJson('/api/admin/currencies')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.code', 'BTC')
            ->assertJsonPath('data.1.code', 'ETH');
    }
}
