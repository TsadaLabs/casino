<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\User;
use App\Models\Wallet;
use Tests\Traits\RefreshAllDatabases;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminPlayerWalletTest extends TestCase
{
    use RefreshAllDatabases;

    public function test_admin_can_view_player_wallets(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $player = User::factory()->create(['role' => 'player']);

        $currency = Currency::factory()->create([
            'code' => 'USDT',
            'precision' => 6,
        ]);

        Wallet::factory()->create([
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

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/admin/players/'.$player->id.'/wallets');

        $response->assertOk();
        $response->assertJsonCount(2, 'data');
        $response->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'currency_id',
                    'type',
                    'balance_minor',
                    'currency' => ['id', 'code', 'name', 'symbol', 'precision', 'is_default', 'is_enabled', 'sort_order'],
                ],
            ],
        ]);
    }

    public function test_non_admin_cannot_view_player_wallets(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $otherPlayer = User::factory()->create(['role' => 'player']);

        Sanctum::actingAs($otherPlayer);

        $response = $this->getJson('/api/admin/players/'.$player->id.'/wallets');

        $response->assertForbidden();
    }
}
