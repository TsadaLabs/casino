<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class AdminDummyRouteTest extends TestCase
{
    use RefreshAllDatabases;

    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);

        return $admin;
    }

    private function createDummyProvider(): Provider
    {
        return Provider::query()->create([
            'name' => 'Dummy',
            'slug' => 'dummy',
            'type' => Provider::TYPE_PAYMENT,
            'is_active' => true,
            'config' => [
                'dummy' => [
                    'mode' => 'manual',
                    'auto_confirm_deposit' => true,
                    'auto_confirm_withdrawal' => true,
                ],
            ],
        ]);
    }

    public function test_admin_can_list_dummy_routes(): void
    {
        $this->actingAsAdmin();
        $provider = $this->createDummyProvider();
        $currency = Currency::factory()->create(['code' => 'USDT']);

        ProviderCurrencyRoute::query()->create([
            'provider_id' => $provider->id,
            'currency_id' => $currency->id,
            'provider_currency_code' => 'USDT',
            'network_code' => 'INTERNAL',
            'network_label' => 'Test route',
            'direction' => ProviderCurrencyRoute::DIRECTION_BOTH,
            'is_active' => true,
        ]);

        $this->getJson('/api/admin/currency-routes?provider_slug=dummy')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.currency.code', 'USDT')
            ->assertJsonPath('data.0.network_code', 'INTERNAL')
            ->assertJsonPath('data.0.provider.slug', 'dummy');
    }

    public function test_admin_can_create_update_and_delete_dummy_route(): void
    {
        $this->actingAsAdmin();
        $provider = $this->createDummyProvider();
        $currency = Currency::factory()->create(['code' => 'BTC']);

        $createResponse = $this->postJson('/api/admin/currency-routes', [
            'provider_slug' => 'dummy',
            'currency_id' => $currency->id,
            'provider_currency_code' => 'btc',
            'network_code' => 'internal',
            'network_label' => 'Internal route',
            'direction' => ProviderCurrencyRoute::DIRECTION_BOTH,
            'is_active' => true,
        ]);

        $createResponse->assertCreated();
        $routeId = $createResponse->json('data.id');

        $this->assertDatabaseHas('provider_currency_routes', [
            'id' => $routeId,
            'provider_id' => $provider->id,
            'currency_id' => $currency->id,
            'provider_currency_code' => 'BTC',
            'network_code' => 'INTERNAL',
        ]);

        $updateResponse = $this->putJson('/api/admin/currency-routes/'.$routeId, [
            'network_label' => 'Updated internal route',
            'is_active' => false,
        ]);

        $updateResponse->assertOk();
        $updateResponse->assertJsonPath('data.network_label', 'Updated internal route');
        $updateResponse->assertJsonPath('data.is_active', false);

        $this->deleteJson('/api/admin/currency-routes/'.$routeId)->assertNoContent();
        $this->assertDatabaseMissing('provider_currency_routes', ['id' => $routeId]);
    }
}
