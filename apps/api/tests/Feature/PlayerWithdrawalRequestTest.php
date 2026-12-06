<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Event;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use App\Support\Events\EventType;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class PlayerWithdrawalRequestTest extends TestCase
{
    use RefreshAllDatabases;

    public function test_authenticated_player_can_list_own_withdrawal_requests(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $otherPlayer = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['precision' => 2]);
        $route = $this->createWithdrawalRoute($currency->id, 'dummy');

        $playerWallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 1_000,
        ]);

        $otherPlayerWallet = Wallet::factory()->create([
            'user_id' => $otherPlayer->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 1_000,
        ]);

        Sanctum::actingAs($player);

        $this->postJson('/api/player/withdrawal-requests', [
            'amount' => 1.25,
            'wallet_id' => $playerWallet->id,
            'idempotency_key' => 'pl-wd-1',
            'meta' => [
                'provider_currency_route_id' => $route->id,
            ],
        ])->assertCreated();

        Sanctum::actingAs($otherPlayer);
        $this->postJson('/api/player/withdrawal-requests', [
            'amount' => 1.00,
            'wallet_id' => $otherPlayerWallet->id,
            'idempotency_key' => 'pl-wd-other-1',
            'meta' => [
                'provider' => 'dummy',
                'provider_currency_route_id' => $route->id,
            ],
        ])->assertCreated();

        Sanctum::actingAs($player);

        $response = $this->getJson('/api/player/withdrawal-requests?per_page=20');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.idempotency_key', 'pl-wd-1');
        $response->assertJsonPath('data.0.status', WithdrawalRequest::STATUS_CONFIRMED);
    }

    public function test_authenticated_player_can_view_own_withdrawal_request_details(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['precision' => 2]);
        $route = $this->createWithdrawalRoute($currency->id, 'dummy');

        $wallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 1_000,
        ]);

        Sanctum::actingAs($player);

        $createResponse = $this->postJson('/api/player/withdrawal-requests', [
            'amount' => 1.25,
            'wallet_id' => $wallet->id,
            'idempotency_key' => 'pl-wd-show-1',
            'meta' => [
                'provider' => 'dummy',
                'provider_currency_route_id' => $route->id,
            ],
        ])->assertCreated();

        $withdrawalRequestId = (int) $createResponse->json('data.withdrawal_request_id');

        $response = $this->getJson("/api/player/withdrawal-requests/{$withdrawalRequestId}");

        $response->assertOk();
        $response->assertJsonPath('data.id', $withdrawalRequestId);
        $response->assertJsonPath('data.idempotency_key', 'pl-wd-show-1');
        $response->assertJsonPath('data.payment_method.display_name', $route->provider->display_name);
        $response->assertJsonMissingPath('data.provider');
        $response->assertJsonMissingPath('data.provider_id');
        $response->assertJsonMissingPath('data.meta');
    }

    public function test_player_cannot_view_another_players_withdrawal_request_details(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $otherPlayer = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['precision' => 2]);
        $route = $this->createWithdrawalRoute($currency->id, 'dummy');

        $wallet = Wallet::factory()->create([
            'user_id' => $otherPlayer->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 1_000,
        ]);

        Sanctum::actingAs($otherPlayer);

        $createResponse = $this->postJson('/api/player/withdrawal-requests', [
            'amount' => 1.10,
            'wallet_id' => $wallet->id,
            'idempotency_key' => 'pl-wd-other-show-1',
            'meta' => [
                'provider' => 'dummy',
                'provider_currency_route_id' => $route->id,
            ],
        ])->assertCreated();

        $withdrawalRequestId = (int) $createResponse->json('data.withdrawal_request_id');

        Sanctum::actingAs($player);

        $response = $this->getJson("/api/player/withdrawal-requests/{$withdrawalRequestId}");

        $response->assertNotFound();
    }

    public function test_player_cannot_set_wallet_type_in_withdrawal_payload(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['precision' => 2]);
        $route = $this->createWithdrawalRoute($currency->id, 'dummy');

        $wallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 1_000,
        ]);

        Sanctum::actingAs($player);

        $response = $this->postJson('/api/player/withdrawal-requests', [
            'amount' => 1.00,
            'wallet_id' => $wallet->id,
            'wallet_type' => Wallet::TYPE_BONUS,
            'idempotency_key' => 'pl-wd-wallet-type-prohibited-1',
            'meta' => [
                'provider' => 'dummy',
                'provider_currency_route_id' => $route->id,
            ],
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['wallet_type']);
    }

    public function test_player_cannot_set_currency_in_withdrawal_payload(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['precision' => 2]);
        $route = $this->createWithdrawalRoute($currency->id, 'dummy');
        $wallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 1_000,
        ]);

        Sanctum::actingAs($player);

        $response = $this->postJson('/api/player/withdrawal-requests', [
            'amount' => 1.00,
            'wallet_id' => $wallet->id,
            'currency_id' => $currency->id,
            'idempotency_key' => 'pl-wd-currency-prohibited-1',
            'meta' => [
                'provider_currency_route_id' => $route->id,
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['currency_id']);
    }

    public function test_player_cannot_withdraw_from_another_players_wallet(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $otherPlayer = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['precision' => 2]);
        $route = $this->createWithdrawalRoute($currency->id, 'dummy');
        $wallet = Wallet::factory()->create([
            'user_id' => $otherPlayer->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 1_000,
        ]);

        Sanctum::actingAs($player);

        $response = $this->postJson('/api/player/withdrawal-requests', [
            'amount' => 1.00,
            'wallet_id' => $wallet->id,
            'idempotency_key' => 'pl-wd-other-wallet-1',
            'meta' => [
                'provider_currency_route_id' => $route->id,
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['wallet_id']);
        $this->assertDatabaseCount('withdrawal_requests', 0);
    }

    public function test_withdrawal_route_must_support_the_selected_wallet_currency(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $walletCurrency = Currency::factory()->create(['precision' => 2]);
        $routeCurrency = Currency::factory()->create(['precision' => 2]);
        $route = $this->createWithdrawalRoute($routeCurrency->id, 'dummy');
        $wallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $walletCurrency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 1_000,
        ]);

        Sanctum::actingAs($player);

        $response = $this->postJson('/api/player/withdrawal-requests', [
            'amount' => 1.00,
            'wallet_id' => $wallet->id,
            'idempotency_key' => 'pl-wd-route-currency-1',
            'meta' => [
                'provider_currency_route_id' => $route->id,
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['meta.provider_currency_route_id']);
        $this->assertDatabaseCount('withdrawal_requests', 0);
    }

    public function test_withdrawal_request_creation_records_event(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['precision' => 2]);
        $route = $this->createWithdrawalRoute($currency->id, 'dummy');

        $wallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 1_000,
        ]);

        Sanctum::actingAs($player);

        $response = $this->postJson('/api/player/withdrawal-requests', [
            'amount' => 1.15,
            'wallet_id' => $wallet->id,
            'idempotency_key' => 'pl-wd-event-1',
            'meta' => [
                'provider' => 'dummy',
                'provider_currency_route_id' => $route->id,
            ],
        ]);

        $response->assertCreated();

        $this->assertDatabaseHas('events', [
            'event_type' => EventType::WITHDRAWAL_REQUEST_CREATED,
            'user_id' => $player->id,
            'source' => 'withdrawal_service',
        ]);

        $event = Event::query()->where('event_type', EventType::WITHDRAWAL_REQUEST_CREATED)->latest('id')->first();
        $this->assertNotNull($event);
        $this->assertSame('dummy', $event->provider_name);
    }

    private function createWithdrawalRoute(int $currencyId, string $providerSlug): ProviderCurrencyRoute
    {
        $provider = Provider::factory()->create([
            'slug' => $providerSlug,
            'type' => Provider::TYPE_PAYMENT,
            'is_active' => true,
        ]);

        return ProviderCurrencyRoute::query()->create([
            'provider_id' => $provider->id,
            'currency_id' => $currencyId,
            'provider_currency_code' => 'USDT',
            'network_code' => 'TON',
            'network_label' => 'TON',
            'direction' => ProviderCurrencyRoute::DIRECTION_WITHDRAW,
            'is_active' => true,
            'meta' => null,
        ]);
    }
}
