<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;
use Tests\Traits\ReadContracts;

class AdminWithdrawalRequestsTest extends TestCase
{
    use ReadContracts;

    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        Sanctum::actingAs($admin);

        return $admin;
    }

    public function test_guest_cannot_access_withdrawal_request_endpoints(): void
    {
        $this->getJson('/api/admin/withdrawal-requests')->assertUnauthorized();
        $this->postJson('/api/admin/withdrawal-requests/1/approve')->assertUnauthorized();
        $this->postJson('/api/admin/withdrawal-requests/1/reject', ['reason' => 'risk'])->assertUnauthorized();
    }

    public function test_non_admin_cannot_access_withdrawal_request_endpoints(): void
    {
        $fixture = $this->createPendingWithdrawalFixture();
        $player = User::factory()->create(['role' => 'player']);
        Sanctum::actingAs($player);

        $this->getJson('/api/admin/withdrawal-requests')->assertForbidden();
        $this->postJson('/api/admin/withdrawal-requests/'.$fixture['request']->id.'/approve')->assertForbidden();
        $this->postJson('/api/admin/withdrawal-requests/'.$fixture['request']->id.'/reject', ['reason' => 'risk'])->assertForbidden();
    }

    #[Group('catalog-contract')]
    public function test_admin_can_list_and_show_withdrawal_requests(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $headers = ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$admin->createToken('fixture')->plainTextToken];

        $fixture = $this->createPendingWithdrawalFixture();

        $list = $this->contractRead('GET', '/api/admin/withdrawal-requests?status=pending_approval', server: $headers);
        $list->assertOk();
        $list->assertJsonCount(1, 'data');
        $list->assertJsonPath('data.0.id', $fixture['request']->id);
        $list->assertJsonPath('data.0.amount_major', 3);
        $list->assertJsonPath('data.0.provider.slug', 'dummy');
        $list->assertJsonPath('data.0.transaction.status', Transaction::STATUS_PENDING);
        $list->assertJsonMissingPath('data.0.amount_minor');

        $this->contractRead('GET', '/api/admin/withdrawal-requests?requires_manual_approval=0', server: $headers)->assertOk()->assertJsonCount(0, 'data');
        $this->contractRead('GET', '/api/admin/withdrawal-requests?user_id=999999', server: $headers)->assertUnprocessable();
        $this->contractRead('GET', '/api/admin/withdrawal-requests/999999', server: $headers)->assertNotFound();
        $show = $this->contractRead('GET', '/api/admin/withdrawal-requests/'.$fixture['request']->id, server: $headers);
        $show->assertOk();
        $show->assertJsonPath('data.id', $fixture['request']->id);
        $show->assertJsonPath('data.amount_major', 3);
        $show->assertJsonPath('data.user.id', $fixture['player']->id);
        $show->assertJsonPath('data.payment.id', $fixture['payment']->id);
        $show->assertJsonMissingPath('data.amount_minor');
    }

    public function test_admin_can_approve_withdrawal_request(): void
    {
        $admin = $this->actingAsAdmin();
        $fixture = $this->createPendingWithdrawalFixture();

        $response = $this->postJson('/api/admin/withdrawal-requests/'.$fixture['request']->id.'/approve');

        $response->assertOk();
        $response->assertJsonPath('data.status', WithdrawalRequest::STATUS_APPROVED_MANUAL);
        $response->assertJsonPath('data.approved_by', $admin->id);

        $this->assertDatabaseHas('withdrawal_requests', [
            'id' => $fixture['request']->id,
            'status' => WithdrawalRequest::STATUS_CONFIRMED,
            'approved_by' => $admin->id,
        ]);

        $this->assertDatabaseHas('payments', [
            'id' => $fixture['payment']->id,
            'status' => Payment::STATUS_CONFIRMED,
        ]);

        $this->assertDatabaseHas('transactions', [
            'id' => $fixture['transaction']->id,
            'status' => Transaction::STATUS_CONFIRMED,
        ]);
    }

    public function test_admin_can_reject_withdrawal_request_and_refund_balance(): void
    {
        $admin = $this->actingAsAdmin();
        $fixture = $this->createPendingWithdrawalFixture();

        $response = $this->postJson('/api/admin/withdrawal-requests/'.$fixture['request']->id.'/reject', [
            'reason' => 'manual risk decision',
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.status', WithdrawalRequest::STATUS_REJECTED);
        $response->assertJsonPath('data.rejected_by', $admin->id);

        $this->assertDatabaseHas('withdrawal_requests', [
            'id' => $fixture['request']->id,
            'status' => WithdrawalRequest::STATUS_REJECTED,
            'rejected_by' => $admin->id,
            'rejection_reason' => 'manual risk decision',
        ]);

        $this->assertDatabaseHas('payments', [
            'id' => $fixture['payment']->id,
            'status' => Payment::STATUS_CANCELLED,
        ]);

        $this->assertDatabaseHas('transactions', [
            'id' => $fixture['transaction']->id,
            'status' => Transaction::STATUS_FAILED,
        ]);

        $this->assertDatabaseHas('transactions', [
            'wallet_id' => $fixture['wallet']->id,
            'type' => Transaction::TYPE_DEPOSIT,
            'idempotency_key' => 'wr:reject:'.$fixture['request']->id,
            'status' => Transaction::STATUS_CONFIRMED,
            'amount' => 300,
        ]);

        $this->assertDatabaseHas('ledger_entries', [
            'wallet_id' => $fixture['wallet']->id,
            'direction' => LedgerEntry::DIRECTION_CREDIT,
            'amount_minor' => 300,
            'balance_after_minor' => 1000,
        ]);

        $this->assertSame(1000, (int) $fixture['wallet']->fresh()->balance_minor);
    }

    public function test_admin_cannot_approve_non_pending_request(): void
    {
        $this->actingAsAdmin();
        $fixture = $this->createPendingWithdrawalFixture();

        $fixture['request']->forceFill([
            'status' => WithdrawalRequest::STATUS_REJECTED,
        ])->save();

        $response = $this->postJson('/api/admin/withdrawal-requests/'.$fixture['request']->id.'/approve');

        $response->assertStatus(422);
    }

    /**
     * @return array{player: User, wallet: Wallet, transaction: Transaction, payment: Payment, request: WithdrawalRequest}
     */
    private function createPendingWithdrawalFixture(): array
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
            'provider_currency_code' => 'USDT',
            'network_code' => 'TON',
            'network_label' => 'TON',
            'direction' => ProviderCurrencyRoute::DIRECTION_WITHDRAW,
            'is_active' => true,
            'meta' => null,
        ]);

        $wallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 700,
        ]);

        $transaction = Transaction::query()->create([
            'user_id' => $player->id,
            'wallet_id' => $wallet->id,
            'currency_id' => $currency->id,
            'transaction_scope' => Transaction::SCOPE_CASH,
            'type' => Transaction::TYPE_WITHDRAWAL,
            'status' => Transaction::STATUS_PENDING,
            'amount' => 300,
            'idempotency_key' => 'wr-test-1',
            'meta' => [
                'provider' => 'dummy',
            ],
        ]);

        LedgerEntry::query()->create([
            'wallet_id' => $wallet->id,
            'transaction_id' => $transaction->id,
            'direction' => LedgerEntry::DIRECTION_DEBIT,
            'entry_type' => Transaction::TYPE_WITHDRAWAL,
            'amount_minor' => 300,
            'balance_before_minor' => 1000,
            'balance_after_minor' => 700,
            'currency_id' => $currency->id,
            'meta' => [
                'provider' => 'dummy',
            ],
        ]);

        $payment = Payment::query()->create([
            'provider_id' => $provider->id,
            'wallet_id' => $wallet->id,
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'provider_currency_route_id' => $route->id,
            'type' => Payment::TYPE_WITHDRAWAL,
            'status' => Payment::STATUS_PENDING,
            'amount' => '300',
            'amount_minor' => 300,
            'idempotency_key' => 'wr-test-1',
            'requested_network_code' => 'TON',
            'meta' => [
                'provider' => 'dummy',
            ],
        ]);

        $request = WithdrawalRequest::query()->create([
            'user_id' => $player->id,
            'wallet_id' => $wallet->id,
            'currency_id' => $currency->id,
            'provider_id' => $provider->id,
            'provider_currency_route_id' => $route->id,
            'transaction_id' => $transaction->id,
            'payment_id' => $payment->id,
            'status' => WithdrawalRequest::STATUS_PENDING_APPROVAL,
            'amount_minor' => 300,
            'idempotency_key' => 'wr-test-1',
            'requires_manual_approval' => true,
            'requested_to' => 'wallet-address',
        ]);

        return [
            'player' => $player,
            'wallet' => $wallet,
            'transaction' => $transaction,
            'payment' => $payment,
            'request' => $request,
        ];
    }
}
