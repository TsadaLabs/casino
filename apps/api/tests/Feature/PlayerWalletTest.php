<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\User;
use App\Models\Wallet;
use Tests\Traits\RefreshAllDatabases;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlayerWalletTest extends TestCase
{
    use RefreshAllDatabases;

    public function test_unauthorized_access_is_rejected(): void
    {
        $response = $this->getJson('/api/player/wallets');

        $response->assertUnauthorized();
    }

    public function test_authenticated_player_receives_own_wallets_only(): void
    {
        $currencyA = Currency::factory()->create();
        $currencyB = Currency::factory()->create();

        $player = User::factory()->create(['role' => 'player']);
        $otherPlayer = User::factory()->create(['role' => 'player']);

        $walletOne = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currencyA->id,
        ]);

        $walletTwo = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currencyB->id,
        ]);

        $otherWallet = Wallet::factory()->create([
            'user_id' => $otherPlayer->id,
            'currency_id' => $currencyA->id,
        ]);

        Sanctum::actingAs($player);

        $response = $this->getJson('/api/player/wallets');

        $response->assertOk();
        $response->assertJsonCount(2, 'data');

        $walletIds = collect($response->json('data'))->pluck('id')->all();

        $this->assertContains($walletOne->id, $walletIds);
        $this->assertContains($walletTwo->id, $walletIds);
        $this->assertNotContains($otherWallet->id, $walletIds);
    }

    public function test_response_includes_currency_and_balances(): void
    {
        $currency = Currency::factory()->create([
            'code' => 'USDT',
            'name' => 'Tether',
            'symbol' => '₮',
            'precision' => 6,
        ]);

        $player = User::factory()->create(['role' => 'player']);

        $selectedWallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 1500,
        ]);

        Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_BONUS,
            'balance_minor' => 250,
        ]);

        $player->update([
            'selected_wallet_id' => $selectedWallet->id,
        ]);

        Sanctum::actingAs($player);

        $response = $this->getJson('/api/player/wallets');

        $response->assertOk();
        $response->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'currency_id',
                    'type',
                    'balance_minor',
                    'is_selected',
                    'currency' => ['id', 'code', 'name', 'symbol', 'precision', 'is_default', 'is_enabled', 'sort_order'],
                ],
            ],
        ]);
        $response->assertJsonPath('data.0.type', Wallet::TYPE_FUNDS);
        $response->assertJsonPath('data.0.balance_minor', 1500);
        $response->assertJsonPath('data.0.is_selected', true);
        $response->assertJsonPath('data.1.type', Wallet::TYPE_BONUS);
        $response->assertJsonPath('data.1.balance_minor', 250);
        $response->assertJsonPath('data.0.currency.code', 'USDT');
    }

    public function test_player_can_select_own_funds_wallet(): void
    {
        $currency = Currency::factory()->create();
        $player = User::factory()->create(['role' => 'player']);

        $wallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
        ]);

        Sanctum::actingAs($player);

        $response = $this->putJson("/api/player/wallets/{$wallet->id}/select");

        $response->assertOk();
        $response->assertJsonPath('data.id', $wallet->id);
        $response->assertJsonPath('data.is_selected', true);

        $this->assertDatabaseHas('users', [
            'id' => $player->id,
            'selected_wallet_id' => $wallet->id,
        ]);
    }

    public function test_player_cannot_select_wallet_of_another_user(): void
    {
        $currency = Currency::factory()->create();
        $player = User::factory()->create(['role' => 'player']);
        $otherPlayer = User::factory()->create(['role' => 'player']);

        $otherWallet = Wallet::factory()->create([
            'user_id' => $otherPlayer->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
        ]);

        Sanctum::actingAs($player);

        $response = $this->putJson("/api/player/wallets/{$otherWallet->id}/select");

        $response->assertForbidden();

        $this->assertDatabaseHas('users', [
            'id' => $player->id,
            'selected_wallet_id' => null,
        ]);
    }

    public function test_player_cannot_select_bonus_wallet(): void
    {
        $currency = Currency::factory()->create();
        $player = User::factory()->create(['role' => 'player']);

        $bonusWallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_BONUS,
        ]);

        Sanctum::actingAs($player);

        $response = $this->putJson("/api/player/wallets/{$bonusWallet->id}/select");

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['wallet']);
    }
}
