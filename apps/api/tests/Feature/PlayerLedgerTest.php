<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use App\Models\User;
use App\Models\Wallet;
use Tests\Traits\RefreshAllDatabases;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlayerLedgerTest extends TestCase
{
    use RefreshAllDatabases;

    public function test_player_can_get_wallet_balance(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $wallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'balance_minor' => 777,
        ]);

        Sanctum::actingAs($player);

        $response = $this->getJson("/api/player/wallets/{$wallet->id}/balance");

        $response->assertOk();
        $response->assertJsonPath('data.wallet_id', $wallet->id);
        $response->assertJsonPath('data.balance_minor', 777);
    }

    public function test_player_cannot_get_balance_of_another_users_wallet(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $otherWallet = Wallet::factory()->create();

        Sanctum::actingAs($player);

        $response = $this->getJson("/api/player/wallets/{$otherWallet->id}/balance");

        $response->assertNotFound();
        $response->assertJsonPath('code', 'WALLET_NOT_FOUND');
    }

    public function test_player_can_get_wallet_statement_with_cursor_pagination(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['precision' => 2]);
        $provider = Provider::factory()->create([
            'slug' => 'dummy',
            'type' => Provider::TYPE_PAYMENT,
            'is_active' => true,
        ]);
        $route = ProviderCurrencyRoute::query()->create([
            'provider_id' => $provider->id,
            'currency_id' => $currency->id,
            'provider_currency_code' => $currency->code,
            'network_code' => 'TON',
            'direction' => ProviderCurrencyRoute::DIRECTION_DEPOSIT,
            'is_active' => true,
        ]);
        $wallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'balance_minor' => 0,
        ]);

        Sanctum::actingAs($player);

        $this->postJson('/api/player/deposit-requests', [
            'amount' => 100,
            'currency_id' => $currency->id,
            'meta' => ['provider_currency_route_id' => $route->id],
            'idempotency_key' => 'stmt-1',
        ])->assertCreated();

        $this->postJson('/api/player/deposit-requests', [
            'amount' => 50,
            'currency_id' => $currency->id,
            'meta' => ['provider_currency_route_id' => $route->id],
            'idempotency_key' => 'stmt-2',
        ])->assertCreated();

        $firstPage = $this->getJson("/api/player/wallets/{$wallet->id}/statement?limit=1");
        $firstPage->assertOk();
        $firstPage->assertJsonCount(1, 'data');
        $firstPage->assertJsonPath('data.0.direction', 'credit');

        $cursor = $firstPage->json('meta.next_cursor');
        $this->assertNotNull($cursor);

        $secondPage = $this->getJson("/api/player/wallets/{$wallet->id}/statement?limit=1&cursor={$cursor}");
        $secondPage->assertOk();
        $secondPage->assertJsonCount(1, 'data');
    }
}
