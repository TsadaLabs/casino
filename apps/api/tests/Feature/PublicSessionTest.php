<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Game;
use App\Models\Provider;
use App\Models\Session;
use App\Models\SlotegratorGame;
use App\Support\Events\EventType;
use Tests\Traits\RefreshAllDatabases;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class PublicSessionTest extends TestCase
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

    public function test_demo_session_can_be_created_without_authentication(): void
    {
        $currency = Currency::factory()->create(['is_enabled' => true]);
        $game = Game::factory()->create();
        $game->currencies()->attach($currency->id);
        $this->createSlotegratorLink($game);

        Http::fake([
            'https://slotegrator.example.test/games/init-demo' => Http::response([
                'url' => 'https://launch.example.test/public-demo-session',
            ], 200),
        ]);

        $response = $this->postJson('/api/public/sessions', [
            'game_id' => $game->id,
            'currency_id' => $currency->id,
            'session_type' => 'demo',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.redirect_url', 'https://launch.example.test/public-demo-session');

        $this->assertDatabaseHas('game_sessions', [
            'user_id' => null,
            'game_id' => $game->id,
            'currency_id' => $currency->id,
            'session_type' => 'demo',
            'redirect_url' => 'https://launch.example.test/public-demo-session',
            'status' => Session::STATUS_SUCCESS,
            'error_code' => null,
        ]);

        $session = Session::query()
            ->whereNull('user_id')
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

    public function test_public_sessions_reject_non_demo_type(): void
    {
        $currency = Currency::factory()->create(['is_enabled' => true]);
        $game = Game::factory()->create();
        $game->currencies()->attach($currency->id);

        $response = $this->postJson('/api/public/sessions', [
            'game_id' => $game->id,
            'currency_id' => $currency->id,
            'session_type' => 'real',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['session_type']);
    }

    public function test_public_demo_session_returns_classified_error_when_provider_is_not_enabled_for_contract(): void
    {
        $currency = Currency::factory()->create(['is_enabled' => true]);
        $game = Game::factory()->create();
        $game->currencies()->attach($currency->id);
        $this->createSlotegratorLink($game);

        Http::fake([
            'https://slotegrator.example.test/games/init-demo' => Http::response([
                'name' => 'Not Found',
                'message' => 'This provider is not enabled for your contract',
                'code' => 0,
                'status' => 404,
            ], 404),
        ]);

        $response = $this->postJson('/api/public/sessions', [
            'game_id' => $game->id,
            'currency_id' => $currency->id,
            'session_type' => 'demo',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('error_code', 'provider_contract_not_enabled');
        $response->assertJsonStructure(['message', 'error_code', 'error_id']);

        $this->assertDatabaseHas('game_sessions', [
            'user_id' => null,
            'game_id' => $game->id,
            'currency_id' => $currency->id,
            'session_type' => 'demo',
            'status' => Session::STATUS_FAILED,
            'error_code' => 'provider_contract_not_enabled',
        ]);

        $this->assertDatabaseHas('events', [
            'event_type' => EventType::GAME_LAUNCH_FAILED,
            'user_id' => null,
            'error_code' => 'provider_contract_not_enabled',
            'provider_name' => 'slotegrator',
            'source' => 'public_session_controller',
        ]);
    }
}
