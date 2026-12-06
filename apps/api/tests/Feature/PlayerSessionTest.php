<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Game;
use App\Models\Provider;
use App\Models\Session;
use App\Models\SlotegratorGame;
use App\Models\User;
use App\Models\Wallet;
use App\Support\Events\EventType;
use Tests\Traits\RefreshAllDatabases;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlayerSessionTest extends TestCase
{
    use RefreshAllDatabases;

    private function createSlotegratorLink(Game $game): void
    {
        Provider::query()->create([
            'name' => 'Slotegrator',
            'slug' => 'slotegrator',
            'type' => Provider::TYPE_GAME,
            'is_active' => true,
            'config' => [
                'slotegrator' => [
                    'base_url' => 'https://slotegrator.example.test',
                    'merchant_id' => 'merchant-test',
                    'merchant_key' => 'merchant-key-test',
                    'timeout' => 10,
                    'verify_ssl' => false,
                ],
            ],
        ]);

        SlotegratorGame::query()->create([
            'game_id' => $game->id,
            'uuid' => (string) Str::uuid(),
            'name' => 'Linked Slotegrator Game',
            'is_active' => true,
        ]);
    }

    public function test_demo_session_requires_authentication_on_player_endpoint(): void
    {
        $currency = Currency::factory()->create(['is_enabled' => true]);
        $game = Game::factory()->create();
        $game->currencies()->attach($currency->id);

        $response = $this->postJson('/api/player/sessions', [
            'game_id' => $game->id,
            'currency_id' => $currency->id,
            'session_type' => 'demo',
        ]);

        $response->assertUnauthorized();
    }

    public function test_real_session_requires_authentication(): void
    {
        $currency = Currency::factory()->create(['is_enabled' => true]);
        $game = Game::factory()->create();
        $game->currencies()->attach($currency->id);

        $response = $this->postJson('/api/player/sessions', [
            'game_id' => $game->id,
            'currency_id' => $currency->id,
            'session_type' => 'real',
        ]);

        $response->assertUnauthorized();
    }

    public function test_real_session_requires_funds_wallet_for_selected_currency(): void
    {
        $currency = Currency::factory()->create(['is_enabled' => true]);
        $game = Game::factory()->create();
        $game->currencies()->attach($currency->id);

        $player = User::factory()->create(['role' => 'player']);

        Sanctum::actingAs($player);

        $response = $this->postJson('/api/player/sessions', [
            'game_id' => $game->id,
            'currency_id' => $currency->id,
            'session_type' => 'real',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['currency_id']);
    }

    public function test_real_session_can_be_created_for_authenticated_player_with_funds_wallet(): void
    {
        $currency = Currency::factory()->create(['is_enabled' => true]);
        $game = Game::factory()->create();
        $game->currencies()->attach($currency->id);
        $this->createSlotegratorLink($game);

        $player = User::factory()->create(['role' => 'player']);

        Http::fake([
            'https://slotegrator.example.test/games/init' => Http::response([
                'url' => 'https://launch.example.test/real-session',
            ], 200),
        ]);

        Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 0,
        ]);

        Sanctum::actingAs($player);

        $response = $this->postJson('/api/player/sessions', [
            'game_id' => $game->id,
            'currency_id' => $currency->id,
            'session_type' => 'real',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.redirect_url', 'https://launch.example.test/real-session');

        $this->assertDatabaseHas('game_sessions', [
            'user_id' => $player->id,
            'game_id' => $game->id,
            'currency_id' => $currency->id,
            'session_type' => 'real',
            'redirect_url' => 'https://launch.example.test/real-session',
            'status' => Session::STATUS_SUCCESS,
            'error_code' => null,
        ]);

        $session = Session::query()
            ->where('user_id', $player->id)
            ->where('game_id', $game->id)
            ->where('currency_id', $currency->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($session);

        Http::assertSent(function ($request) use ($session): bool {
            return (string) $request['session_id'] === (string) $session->id;
        });

        Http::assertSentCount(1);
    }

    public function test_session_creation_rejects_currency_not_attached_to_game(): void
    {
        $currency = Currency::factory()->create(['is_enabled' => true]);
        $otherCurrency = Currency::factory()->create(['is_enabled' => true]);
        $game = Game::factory()->create();
        $game->currencies()->attach($currency->id);

        $player = User::factory()->create(['role' => 'player']);
        Sanctum::actingAs($player);

        $response = $this->postJson('/api/player/sessions', [
            'game_id' => $game->id,
            'currency_id' => $otherCurrency->id,
            'session_type' => 'demo',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['currency_id']);
    }

    public function test_demo_session_can_be_created_for_authenticated_player(): void
    {
        $currency = Currency::factory()->create(['is_enabled' => true]);
        $game = Game::factory()->create();
        $game->currencies()->attach($currency->id);
        $this->createSlotegratorLink($game);

        $player = User::factory()->create(['role' => 'player']);

        Http::fake([
            'https://slotegrator.example.test/games/init-demo' => Http::response([
                'url' => 'https://launch.example.test/demo-session',
            ], 200),
        ]);

        Sanctum::actingAs($player);

        $response = $this->postJson('/api/player/sessions', [
            'game_id' => $game->id,
            'currency_id' => $currency->id,
            'session_type' => 'demo',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.redirect_url', 'https://launch.example.test/demo-session');

        $this->assertDatabaseHas('game_sessions', [
            'user_id' => $player->id,
            'game_id' => $game->id,
            'currency_id' => $currency->id,
            'session_type' => 'demo',
            'redirect_url' => 'https://launch.example.test/demo-session',
            'status' => Session::STATUS_SUCCESS,
            'error_code' => null,
        ]);

        $session = Session::query()
            ->where('user_id', $player->id)
            ->where('game_id', $game->id)
            ->where('currency_id', $currency->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($session);

        Http::assertSent(function ($request) use ($session): bool {
            return (string) $request['session_id'] === (string) $session->id;
        });

        Http::assertSentCount(1);
    }

    public function test_session_creation_rejects_game_without_active_provider_link(): void
    {
        $currency = Currency::factory()->create(['is_enabled' => true]);
        $game = Game::factory()->create();
        $game->currencies()->attach($currency->id);

        $player = User::factory()->create(['role' => 'player']);
        Sanctum::actingAs($player);

        $response = $this->postJson('/api/player/sessions', [
            'game_id' => $game->id,
            'currency_id' => $currency->id,
            'session_type' => 'demo',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['game_id']);
    }

    public function test_session_creation_returns_classified_error_when_provider_is_not_enabled_for_contract(): void
    {
        $currency = Currency::factory()->create(['is_enabled' => true]);
        $game = Game::factory()->create();
        $game->currencies()->attach($currency->id);
        $this->createSlotegratorLink($game);

        $player = User::factory()->create(['role' => 'player']);
        Sanctum::actingAs($player);

        Http::fake([
            'https://slotegrator.example.test/games/init' => Http::response([
                'name' => 'Not Found',
                'message' => 'This provider is not enabled for your contract',
                'code' => 0,
                'status' => 404,
            ], 404),
        ]);

        Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 0,
        ]);

        $response = $this->postJson('/api/player/sessions', [
            'game_id' => $game->id,
            'currency_id' => $currency->id,
            'session_type' => 'real',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('error_code', 'provider_contract_not_enabled');
        $response->assertJsonStructure(['message', 'error_code', 'error_id']);

        $this->assertDatabaseHas('game_sessions', [
            'user_id' => $player->id,
            'game_id' => $game->id,
            'currency_id' => $currency->id,
            'session_type' => 'real',
            'status' => Session::STATUS_FAILED,
            'error_code' => 'provider_contract_not_enabled',
        ]);

        $this->assertDatabaseHas('events', [
            'event_type' => EventType::GAME_LAUNCH_FAILED,
            'user_id' => $player->id,
            'error_code' => 'provider_contract_not_enabled',
            'provider_name' => 'slotegrator',
            'source' => 'player_session_controller',
        ]);
    }
}
