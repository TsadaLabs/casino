<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\DepositRequest;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use App\Settings\WithdrawalSettings;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;
use Tests\Traits\ReadContracts;

class PlayerTransactionTest extends TestCase
{
    use ReadContracts;

    public function test_unauthenticated_user_cannot_create_deposit_request(): void
    {
        $response = $this->postJson('/api/player/deposit-requests', []);

        $response->assertUnauthorized();
    }

    public function test_authenticated_player_can_create_deposit_request(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['precision' => 2]);
        $route = $this->createDepositRoute($currency->id, 'dummy');
        $wallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 100,
        ]);

        Sanctum::actingAs($player);

        $response = $this->postJson('/api/player/deposit-requests', [
            'amount' => 1.55,
            'currency_id' => $currency->id,
            'idempotency_key' => 'dep-1',
            'meta' => [
                'provider_currency_route_id' => $route->id,
            ],
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.deposit_status', DepositRequest::STATUS_CONFIRMED);
        $response->assertJsonPath('data.wallet_id', $wallet->id);
        $response->assertJsonPath('data.user_id', $player->id);
        $response->assertJsonPath('data.currency_id', $currency->id);
        $response->assertJsonPath('data.balance_after_minor', 255);
        $response->assertJsonPath('data.idempotent_replay', false);

        $paymentId = (int) $response->json('data.payment_id');
        $this->assertGreaterThan(0, $paymentId);

        $this->assertDatabaseHas('transactions', [
            'user_id' => $player->id,
            'wallet_id' => $wallet->id,
            'currency_id' => $currency->id,
            'transaction_scope' => Transaction::SCOPE_CASH,
            'type' => Transaction::TYPE_DEPOSIT,
            'status' => Transaction::STATUS_CONFIRMED,
            'amount' => 155,
            'idempotency_key' => 'dep-1',
        ]);

        $this->assertDatabaseHas('payments', [
            'provider_id' => $route->provider_id,
            'wallet_id' => $wallet->id,
            'type' => Payment::TYPE_DEPOSIT,
            'status' => Payment::STATUS_CONFIRMED,
            'amount' => '1.55',
            'amount_minor' => 155,
            'idempotency_key' => 'dep-1',
        ]);

        $this->assertDatabaseHas('deposit_requests', [
            'user_id' => $player->id,
            'wallet_id' => $wallet->id,
            'provider_currency_route_id' => $route->id,
            'status' => DepositRequest::STATUS_CONFIRMED,
            'amount_minor' => 155,
            'idempotency_key' => 'dep-1',
        ]);

        $this->assertDatabaseHas('ledger_entries', [
            'wallet_id' => $wallet->id,
            'direction' => LedgerEntry::DIRECTION_CREDIT,
            'amount_minor' => 155,
            'balance_before_minor' => 100,
            'balance_after_minor' => 255,
            'currency_id' => $currency->id,
        ]);

        $this->assertSame(255, $wallet->fresh()->balance_minor);
    }

    public function test_wallet_field_is_required_for_withdrawal(): void
    {
        $player = User::factory()->create(['role' => 'player']);

        Sanctum::actingAs($player);

        $response = $this->postJson('/api/player/withdrawal-requests', [
            'amount' => 100,
            'idempotency_key' => 'wd-1',
            'meta' => [
                'provider' => 'dummy',
                'provider_currency_route_id' => 1,
            ],
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['wallet_id']);
    }

    public function test_idempotency_key_prevents_duplicate_transactions(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['precision' => 2]);
        $wallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 10,
        ]);

        Sanctum::actingAs($player);

        $payload = [
            'amount' => 0.5,
            'currency_id' => $currency->id,
            'idempotency_key' => 'idem-1',
            'meta' => [
                'provider' => 'dummy',
                'provider_currency_route_id' => $this->createDepositRoute($currency->id, 'dummy')->id,
            ],
        ];

        $first = $this->postJson('/api/player/deposit-requests', $payload);
        $second = $this->postJson('/api/player/deposit-requests', $payload);

        $first->assertCreated();
        $second->assertOk();

        $this->assertSame($first->json('data.transaction_id'), $second->json('data.transaction_id'));
        $this->assertSame($first->json('data.deposit_request_id'), $second->json('data.deposit_request_id'));
        $second->assertJsonPath('data.idempotent_replay', true);

        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('ledger_entries', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('deposit_requests', 1);
        $this->assertSame(60, $wallet->fresh()->balance_minor);
    }

    public function test_authenticated_player_can_create_withdrawal_transaction(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['precision' => 2]);
        $route = $this->createWithdrawalRoute($currency->id, 'dummy');
        $wallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 500,
        ]);

        Sanctum::actingAs($player);

        $response = $this->postJson('/api/player/withdrawal-requests', [
            'amount' => 1.2,
            'wallet_id' => $wallet->id,
            'idempotency_key' => 'wd-ok-1',
            'meta' => [
                'provider' => 'dummy',
                'provider_currency_route_id' => $route->id,
            ],
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.transaction_scope', Transaction::SCOPE_CASH);
        $response->assertJsonPath('data.balance_after_minor', 380);
        $response->assertJsonPath('data.approval_required', false);
        $response->assertJsonPath('data.withdrawal_status', WithdrawalRequest::STATUS_APPROVED_AUTO);

        $this->assertDatabaseHas('ledger_entries', [
            'wallet_id' => $wallet->id,
            'direction' => LedgerEntry::DIRECTION_DEBIT,
            'amount_minor' => 120,
            'balance_before_minor' => 500,
            'balance_after_minor' => 380,
        ]);

        $this->assertDatabaseHas('transactions', [
            'wallet_id' => $wallet->id,
            'type' => Transaction::TYPE_WITHDRAWAL,
            'status' => Transaction::STATUS_CONFIRMED,
            'idempotency_key' => 'wd-ok-1',
        ]);

        $this->assertDatabaseHas('payments', [
            'provider_id' => $route->provider_id,
            'wallet_id' => $wallet->id,
            'type' => 'withdrawal',
            'status' => 'confirmed',
            'idempotency_key' => 'wd-ok-1',
        ]);

        $this->assertDatabaseHas('withdrawal_requests', [
            'user_id' => $player->id,
            'wallet_id' => $wallet->id,
            'provider_currency_route_id' => $route->id,
            'status' => WithdrawalRequest::STATUS_CONFIRMED,
            'idempotency_key' => 'wd-ok-1',
            'requires_manual_approval' => false,
        ]);

        $this->assertSame(380, $wallet->fresh()->balance_minor);
    }

    public function test_withdrawal_fails_when_insufficient_funds(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['precision' => 2]);
        $route = $this->createWithdrawalRoute($currency->id, 'dummy');
        $wallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 40,
        ]);

        Sanctum::actingAs($player);

        $response = $this->postJson('/api/player/withdrawal-requests', [
            'amount' => 0.8,
            'wallet_id' => $wallet->id,
            'idempotency_key' => 'wd-80',
            'meta' => [
                'provider' => 'dummy',
                'provider_currency_route_id' => $route->id,
            ],
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('code', 'INSUFFICIENT_FUNDS');

        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('ledger_entries', 0);
        $this->assertSame(40, $wallet->fresh()->balance_minor);
    }

    public function test_withdrawal_requires_manual_approval_when_threshold_is_reached(): void
    {
        $settings = app(WithdrawalSettings::class);
        $settings->manual_approval_enabled = true;
        $settings->manual_approval_threshold_minor = 100;
        $settings->save();

        $player = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['precision' => 2]);
        $route = $this->createWithdrawalRoute($currency->id, 'dummy');
        $wallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 300,
        ]);

        Sanctum::actingAs($player);

        $response = $this->postJson('/api/player/withdrawal-requests', [
            'amount' => 1.00,
            'wallet_id' => $wallet->id,
            'idempotency_key' => 'wd-threshold-1',
            'meta' => [
                'provider' => 'dummy',
                'provider_currency_route_id' => $route->id,
            ],
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.approval_required', true);
        $response->assertJsonPath('data.withdrawal_status', WithdrawalRequest::STATUS_PENDING_APPROVAL);

        $this->assertDatabaseHas('withdrawal_requests', [
            'idempotency_key' => 'wd-threshold-1',
            'status' => WithdrawalRequest::STATUS_PENDING_APPROVAL,
            'requires_manual_approval' => true,
            'amount_minor' => 100,
        ]);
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

    private function createDepositRoute(int $currencyId, string $providerSlug): ProviderCurrencyRoute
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
            'direction' => ProviderCurrencyRoute::DIRECTION_DEPOSIT,
            'is_active' => true,
            'meta' => null,
        ]);
    }

    #[Group('catalog-contract')]
    public function test_player_transactions_index_excludes_game_scope_by_default(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $otherPlayer = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['precision' => 2]);
        $wallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 1000,
        ]);

        $cash = Transaction::query()->create([
            'user_id' => $player->id,
            'wallet_id' => $wallet->id,
            'currency_id' => $currency->id,
            'transaction_scope' => Transaction::SCOPE_CASH,
            'type' => Transaction::TYPE_DEPOSIT,
            'status' => Transaction::STATUS_CONFIRMED,
            'amount' => 200,
            'idempotency_key' => 'idx-cash-1',
            'meta' => [],
        ]);

        $game = Transaction::query()->create([
            'user_id' => $player->id,
            'wallet_id' => $wallet->id,
            'currency_id' => $currency->id,
            'transaction_scope' => Transaction::SCOPE_GAME,
            'type' => Transaction::TYPE_WITHDRAWAL,
            'status' => Transaction::STATUS_CONFIRMED,
            'amount' => 100,
            'idempotency_key' => 'idx-game-1',
            'meta' => [],
        ]);

        Transaction::query()->create([
            'user_id' => $otherPlayer->id,
            'wallet_id' => $wallet->id,
            'currency_id' => $currency->id,
            'transaction_scope' => Transaction::SCOPE_CASH,
            'type' => Transaction::TYPE_DEPOSIT,
            'status' => Transaction::STATUS_CONFIRMED,
            'amount' => 300,
            'idempotency_key' => 'idx-other-1',
            'meta' => [],
        ]);

        $headers = ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$player->createToken('contract')->plainTextToken];

        $response = $this->contractRead('GET', '/api/player/transactions?per_page=20', server: $headers);

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $cash->id);
        $response->assertJsonPath('data.0.transaction_scope', Transaction::SCOPE_CASH);

        $responseWithScope = $this->contractRead('GET', '/api/player/transactions?transaction_scope=game', server: $headers);
        $responseWithScope->assertOk();
        $responseWithScope->assertJsonCount(1, 'data');
        $responseWithScope->assertJsonPath('data.0.id', $game->id);
        $responseWithScope->assertJsonPath('data.0.transaction_scope', Transaction::SCOPE_GAME);
    }
}
