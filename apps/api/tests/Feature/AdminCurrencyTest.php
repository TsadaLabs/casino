<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\User;
use App\Models\Wallet;
use Tests\Traits\RefreshAllDatabases;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminCurrencyTest extends TestCase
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

    public function test_guest_cannot_access_admin_currencies_endpoints(): void
    {
        $response = $this->getJson('/api/admin/currencies');

        $response->assertUnauthorized();
    }

    public function test_non_admin_user_cannot_access_admin_currencies_endpoints(): void
    {
        $user = User::factory()->create([
            'role' => 'player',
        ]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/admin/currencies');

        $response->assertForbidden();
    }

    public function test_admin_can_list_currencies_with_cursor_pagination(): void
    {
        $this->actingAsAdmin();
        Currency::factory()->count(5)->create();

        $response = $this->getJson('/api/admin/currencies?per_page=2');

        $response->assertOk();
        $response->assertJsonCount(2, 'data');
        $response->assertJsonStructure([
            'data' => [
                '*' => ['id', 'code', 'name', 'symbol', 'precision', 'is_default', 'is_enabled', 'sort_order'],
            ],
            'links' => ['first', 'last', 'prev', 'next'],
            'meta' => ['path', 'per_page', 'next_cursor', 'prev_cursor'],
        ]);
    }

    public function test_store_creates_currency_and_forces_first_default(): void
    {
        $this->actingAsAdmin();

        User::factory()->create(['role' => 'player']);
        User::factory()->create(['role' => 'player']);
        User::factory()->create(['role' => 'admin']);

        $response = $this->postJson('/api/admin/currencies', [
            'code' => 'btc',
            'name' => 'Bitcoin',
            'precision' => 8,
            'is_enabled' => true,
            'is_default' => false,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.code', 'BTC');
        $response->assertJsonPath('data.is_default', true);

        $this->assertDatabaseHas('currencies', [
            'code' => 'BTC',
            'is_default' => true,
        ]);
        $this->assertDatabaseCount('wallets', 2);
    }

    public function test_setting_new_default_unsets_previous_default(): void
    {
        $this->actingAsAdmin();

        $first = Currency::factory()->create([
            'code' => 'USDT',
            'name' => 'Tether (USDT)',
            'is_default' => true,
            'is_enabled' => true,
        ]);

        $second = Currency::factory()->create([
            'code' => 'USDC',
            'name' => 'USD Coin (USDC)',
            'is_default' => false,
            'is_enabled' => true,
        ]);

        $response = $this->putJson('/api/admin/currencies/'.$second->id, [
            'is_default' => true,
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.id', $second->id);
        $response->assertJsonPath('data.is_default', true);

        $this->assertDatabaseHas('currencies', [
            'id' => $first->id,
            'is_default' => false,
        ]);

        $this->assertDatabaseHas('currencies', [
            'id' => $second->id,
            'is_default' => true,
        ]);
    }

    public function test_cannot_disable_default_currency(): void
    {
        $this->actingAsAdmin();

        $defaultCurrency = Currency::factory()->create([
            'code' => 'USDT',
            'is_default' => true,
            'is_enabled' => true,
        ]);

        $response = $this->putJson('/api/admin/currencies/'.$defaultCurrency->id, [
            'is_enabled' => false,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['is_enabled']);
    }

    public function test_cannot_delete_default_currency(): void
    {
        $this->actingAsAdmin();

        $defaultCurrency = Currency::factory()->create([
            'code' => 'USDT',
            'is_default' => true,
        ]);

        $response = $this->deleteJson('/api/admin/currencies/'.$defaultCurrency->id);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['currency']);
    }

    public function test_admin_can_delete_non_default_currency(): void
    {
        $this->actingAsAdmin();

        Currency::factory()->create([
            'code' => 'USDT',
            'is_default' => true,
        ]);

        $currency = Currency::factory()->create([
            'code' => 'BNB',
            'is_default' => false,
        ]);

        $response = $this->deleteJson('/api/admin/currencies/'.$currency->id);

        $response->assertNoContent();
        $this->assertDatabaseMissing('currencies', ['id' => $currency->id]);
    }

    public function test_admin_cannot_delete_currency_with_wallets(): void
    {
        $this->actingAsAdmin();

        $player = User::factory()->create([
            'role' => 'player',
        ]);

        Currency::factory()->create([
            'code' => 'USDT',
            'is_default' => true,
            'is_enabled' => true,
        ]);

        $response = $this->postJson('/api/admin/currencies', [
            'code' => 'BNB',
            'name' => 'BNB',
            'is_enabled' => true,
        ]);

        $currencyId = $response->json('data.id');

        $this->assertDatabaseHas('wallets', [
            'user_id' => $player->id,
            'currency_id' => $currencyId,
            'type' => Wallet::TYPE_FUNDS,
        ]);

        $deleteResponse = $this->deleteJson('/api/admin/currencies/'.$currencyId);

        $deleteResponse->assertStatus(422);
        $deleteResponse->assertJsonValidationErrors(['currency']);
    }
}
