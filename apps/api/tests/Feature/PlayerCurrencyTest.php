<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\User;
use Tests\Traits\RefreshAllDatabases;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlayerCurrencyTest extends TestCase
{
    use RefreshAllDatabases;

    public function test_unauthenticated_user_cannot_access_player_currencies(): void
    {
        $response = $this->getJson('/api/player/currencies');

        $response->assertUnauthorized();
    }

    public function test_authenticated_player_receives_only_enabled_currencies(): void
    {
        $player = User::factory()->create(['role' => 'player']);

        $enabledCurrency = Currency::factory()->create([
            'code' => 'USDT',
            'is_enabled' => true,
        ]);

        Currency::factory()->create([
            'code' => 'BTC',
            'is_enabled' => false,
        ]);

        Sanctum::actingAs($player);

        $response = $this->getJson('/api/player/currencies');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $enabledCurrency->id);
        $response->assertJsonPath('data.0.code', 'USDT');
    }
}
