<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\DepositRequest;
use App\Models\Payment;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class PlayerPaymentsTest extends TestCase
{
    use RefreshAllDatabases;

    public function test_player_can_list_payments_with_request_statuses(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $otherPlayer = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'USDT', 'precision' => 2]);
        $wallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
        ]);
        $otherWallet = Wallet::factory()->create([
            'user_id' => $otherPlayer->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
        ]);
        $provider = Provider::factory()->create([
            'slug' => 'dummy',
            'type' => Provider::TYPE_PAYMENT,
            'is_active' => true,
        ]);
        $route = ProviderCurrencyRoute::query()->create([
            'provider_id' => $provider->id,
            'currency_id' => $currency->id,
            'provider_currency_code' => 'USDT',
            'network_code' => 'TON',
            'network_label' => 'TON',
            'direction' => ProviderCurrencyRoute::DIRECTION_BOTH,
            'is_active' => true,
        ]);

        $depositTransaction = Transaction::query()->create([
            'user_id' => $player->id,
            'wallet_id' => $wallet->id,
            'currency_id' => $currency->id,
            'transaction_scope' => Transaction::SCOPE_CASH,
            'type' => Transaction::TYPE_DEPOSIT,
            'status' => Transaction::STATUS_CONFIRMED,
            'amount' => 1000,
            'idempotency_key' => 'pay-dep-1',
            'meta' => [],
        ]);

        $depositPayment = Payment::query()->create([
            'provider_id' => $provider->id,
            'wallet_id' => $wallet->id,
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'provider_currency_route_id' => $route->id,
            'type' => Payment::TYPE_DEPOSIT,
            'status' => Payment::STATUS_CONFIRMED,
            'amount' => '10',
            'amount_minor' => 1000,
            'idempotency_key' => 'pay-dep-1',
        ]);

        DepositRequest::query()->create([
            'user_id' => $player->id,
            'wallet_id' => $wallet->id,
            'currency_id' => $currency->id,
            'provider_id' => $provider->id,
            'provider_currency_route_id' => $route->id,
            'transaction_id' => $depositTransaction->id,
            'payment_id' => $depositPayment->id,
            'status' => DepositRequest::STATUS_CONFIRMED,
            'amount_minor' => 1000,
            'idempotency_key' => 'pay-dep-1',
        ]);

        $withdrawalPayment = Payment::query()->create([
            'provider_id' => $provider->id,
            'wallet_id' => $wallet->id,
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'provider_currency_route_id' => $route->id,
            'type' => Payment::TYPE_WITHDRAWAL,
            'status' => Payment::STATUS_PENDING,
            'amount' => '3',
            'amount_minor' => 300,
            'idempotency_key' => 'pay-wd-1',
        ]);

        $withdrawalTransaction = Transaction::query()->create([
            'user_id' => $player->id,
            'wallet_id' => $wallet->id,
            'currency_id' => $currency->id,
            'transaction_scope' => Transaction::SCOPE_CASH,
            'type' => Transaction::TYPE_WITHDRAWAL,
            'status' => Transaction::STATUS_PENDING,
            'amount' => 300,
            'idempotency_key' => 'pay-wd-1',
            'meta' => [],
        ]);

        WithdrawalRequest::query()->create([
            'user_id' => $player->id,
            'wallet_id' => $wallet->id,
            'currency_id' => $currency->id,
            'provider_id' => $provider->id,
            'provider_currency_route_id' => $route->id,
            'transaction_id' => $withdrawalTransaction->id,
            'payment_id' => $withdrawalPayment->id,
            'status' => WithdrawalRequest::STATUS_PENDING_APPROVAL,
            'amount_minor' => 300,
            'idempotency_key' => 'pay-wd-1',
            'requires_manual_approval' => true,
            'requested_to' => 'wallet-address',
        ]);

        Payment::query()->create([
            'provider_id' => $provider->id,
            'wallet_id' => $otherWallet->id,
            'user_id' => $otherPlayer->id,
            'currency_id' => $currency->id,
            'provider_currency_route_id' => $route->id,
            'type' => Payment::TYPE_DEPOSIT,
            'status' => Payment::STATUS_CONFIRMED,
            'amount' => '99',
            'amount_minor' => 9900,
            'idempotency_key' => 'pay-other-1',
        ]);

        Sanctum::actingAs($player);

        $response = $this->getJson('/api/player/payments?per_page=20');

        $response->assertOk();
        $response->assertJsonCount(2, 'data');
        $response->assertJsonPath('data.0.type', Payment::TYPE_WITHDRAWAL);
        $response->assertJsonPath('data.0.status', WithdrawalRequest::STATUS_PENDING_APPROVAL);
        $response->assertJsonPath('data.0.amount_major', 3);
        $response->assertJsonPath('data.0.requires_manual_approval', true);
        $response->assertJsonPath('data.0.payment_method.display_name', $provider->display_name);
        $response->assertJsonMissingPath('data.0.provider');
        $response->assertJsonPath('data.1.type', Payment::TYPE_DEPOSIT);
        $response->assertJsonPath('data.1.status', DepositRequest::STATUS_CONFIRMED);
        $response->assertJsonPath('data.1.amount_major', 10);
    }
}
