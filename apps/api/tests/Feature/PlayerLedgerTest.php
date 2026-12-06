<?php

namespace Tests\Feature;

use App\Models\Currency;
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
        $currency = Currency::factory()->create();
        $wallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'balance_minor' => 0,
        ]);

        Sanctum::actingAs($player);

        $this->postJson('/api/player/deposit-requests', [
            'amount' => 100,
            'currency_id' => $currency->id,
            'idempotency_key' => 'stmt-1',
        ])->assertCreated();

        $this->postJson('/api/player/deposit-requests', [
            'amount' => 50,
            'currency_id' => $currency->id,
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
