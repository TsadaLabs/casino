<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\LedgerEntry;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class AdminTransactionsTest extends CatalogTestCase
{
    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create([
            'role' => 'admin', 'email_verified_at' => now(),
        ]);

        $this->withToken($admin->createToken('fixture')->plainTextToken);

        return $admin;
    }

    public function test_guest_cannot_access_transactions_endpoints(): void
    {
        $this->getJson('/api/admin/transactions')->assertUnauthorized();
        $this->getJson('/api/admin/transactions/1')->assertUnauthorized();
    }

    public function test_non_admin_cannot_access_transactions_endpoints(): void
    {
        $currency = Currency::factory()->create();
        $owner = User::factory()->create(['role' => 'player']);
        $wallet = Wallet::factory()->create([
            'user_id' => $owner->id,
            'currency_id' => $currency->id,
        ]);

        $transaction = Transaction::query()->create([
            'user_id' => $owner->id,
            'wallet_id' => $wallet->id,
            'currency_id' => $currency->id,
            'transaction_scope' => Transaction::SCOPE_CASH,
            'type' => Transaction::TYPE_DEPOSIT,
            'status' => Transaction::STATUS_CONFIRMED,
            'amount' => 1000,
        ]);

        $player = User::factory()->create([
            'role' => 'player',
        ]);

        $this->withToken($player->createToken('fixture')->plainTextToken);

        $this->getJson('/api/admin/transactions')->assertForbidden();
        $this->getJson('/api/admin/transactions/'.$transaction->id)->assertForbidden();
    }

    public function test_admin_can_list_and_filter_transactions(): void
    {
        $this->actingAsAdmin();

        $currency = Currency::factory()->create(['code' => 'USD']);
        $player = User::factory()->create(['role' => 'player']);

        $wallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 100000,
        ]);

        $deposit = Transaction::query()->create([
            'user_id' => $player->id,
            'wallet_id' => $wallet->id,
            'currency_id' => $currency->id,
            'transaction_scope' => Transaction::SCOPE_CASH,
            'type' => Transaction::TYPE_DEPOSIT,
            'status' => Transaction::STATUS_CONFIRMED,
            'amount' => 5000,
            'idempotency_key' => 'tx:deposit:001',
            'meta' => ['source' => 'manual'],
        ]);

        Transaction::query()->create([
            'user_id' => $player->id,
            'wallet_id' => $wallet->id,
            'currency_id' => $currency->id,
            'transaction_scope' => Transaction::SCOPE_GAME,
            'type' => Transaction::TYPE_WITHDRAWAL,
            'status' => Transaction::STATUS_FAILED,
            'amount' => 1500,
            'idempotency_key' => 'tx:withdrawal:001',
            'meta' => ['reason' => 'insufficient_funds'],
        ]);

        $response = $this->getJson('/api/admin/transactions?status=confirmed&type=deposit&search=deposit:001&per_page=10');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $deposit->id);
        $response->assertJsonPath('data.0.transaction_scope', Transaction::SCOPE_CASH);
        $response->assertJsonPath('data.0.type', Transaction::TYPE_DEPOSIT);
        $response->assertJsonPath('data.0.status', Transaction::STATUS_CONFIRMED);
        $response->assertJsonPath('data.0.currency.code', 'USD');
        $response->assertJsonPath('data.0.user.id', $player->id);
        $response->assertJsonPath('meta.filters.transaction_scope_options.0', Transaction::SCOPE_CASH);
        $response->assertJsonPath('meta.filters.transaction_scope_options.1', Transaction::SCOPE_GAME);
        $response->assertJsonPath('meta.filters.transaction_scope_options.2', Transaction::SCOPE_BONUS);
        $response->assertJsonPath('meta.filters.transaction_scope_options.3', Transaction::SCOPE_ADJUSTMENT);
        $response->assertJsonPath('meta.filters.type_options.0', Transaction::TYPE_DEPOSIT);
        $response->assertJsonPath('meta.filters.type_options.1', Transaction::TYPE_WITHDRAWAL);
        $response->assertJsonPath('meta.filters.type_options.2', Transaction::TYPE_BONUS_ISSUE);
        $response->assertJsonPath('meta.filters.type_options.3', Transaction::TYPE_BONUS_RELEASE);
        $response->assertJsonPath('meta.filters.type_options.4', Transaction::TYPE_BONUS_FORFEIT);
        $response->assertJsonPath('meta.filters.type_options.5', Transaction::TYPE_BONUS_EXPIRE);
        $response->assertJsonPath('meta.filters.status_options.0', Transaction::STATUS_PENDING);
        $response->assertJsonPath('meta.filters.status_options.1', Transaction::STATUS_CONFIRMED);
        $response->assertJsonPath('meta.filters.status_options.2', Transaction::STATUS_FAILED);
    }

    public function test_admin_can_filter_transactions_by_scope(): void
    {
        $this->actingAsAdmin();

        $currency = Currency::factory()->create(['code' => 'USD']);
        $player = User::factory()->create(['role' => 'player']);

        $wallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 100000,
        ]);

        $cashTx = Transaction::query()->create([
            'user_id' => $player->id,
            'wallet_id' => $wallet->id,
            'currency_id' => $currency->id,
            'transaction_scope' => Transaction::SCOPE_CASH,
            'type' => Transaction::TYPE_DEPOSIT,
            'status' => Transaction::STATUS_CONFIRMED,
            'amount' => 5000,
            'idempotency_key' => 'scope-cash-1',
            'meta' => ['source' => 'manual'],
        ]);

        Transaction::query()->create([
            'user_id' => $player->id,
            'wallet_id' => $wallet->id,
            'currency_id' => $currency->id,
            'transaction_scope' => Transaction::SCOPE_GAME,
            'type' => Transaction::TYPE_WITHDRAWAL,
            'status' => Transaction::STATUS_CONFIRMED,
            'amount' => 1200,
            'idempotency_key' => 'scope-game-1',
            'meta' => ['provider' => 'slotegrator'],
        ]);

        $response = $this->getJson('/api/admin/transactions?transaction_scope=cash&per_page=10');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $cashTx->id);
        $response->assertJsonPath('data.0.transaction_scope', Transaction::SCOPE_CASH);
    }

    public function test_admin_can_show_transaction_with_ledger_entry(): void
    {
        $this->actingAsAdmin();

        $currency = Currency::factory()->create(['code' => 'EUR']);
        $player = User::factory()->create(['role' => 'player']);

        $wallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 120000,
        ]);

        $transaction = Transaction::query()->create([
            'user_id' => $player->id,
            'wallet_id' => $wallet->id,
            'currency_id' => $currency->id,
            'transaction_scope' => Transaction::SCOPE_CASH,
            'type' => Transaction::TYPE_WITHDRAWAL,
            'status' => Transaction::STATUS_CONFIRMED,
            'amount' => 3000,
            'idempotency_key' => 'tx:withdrawal:show',
            'meta' => ['provider' => 'manual'],
        ]);

        LedgerEntry::query()->create([
            'wallet_id' => $wallet->id,
            'transaction_id' => $transaction->id,
            'direction' => LedgerEntry::DIRECTION_DEBIT,
            'amount_minor' => 3000,
            'balance_before_minor' => 120000,
            'balance_after_minor' => 117000,
            'currency_id' => $currency->id,
            'meta' => ['note' => 'test'],
        ]);

        $response = $this->getJson('/api/admin/transactions/'.$transaction->id);

        $response->assertOk();
        $response->assertJsonPath('data.id', $transaction->id);
        $response->assertJsonPath('data.wallet.id', $wallet->id);
        $response->assertJsonPath('data.user.id', $player->id);
        $response->assertJsonPath('data.currency.code', 'EUR');
        $response->assertJsonPath('data.ledger_entry.direction', LedgerEntry::DIRECTION_DEBIT);
        $response->assertJsonPath('data.ledger_entry.balance_after_minor', 117000);
    }

    public function test_admin_cursor_retains_large_integer_amounts_and_wallet_scope(): void
    {
        $this->actingAsAdmin();
        $user = User::factory()->create(['role' => 'player']);
        $wallet = Wallet::factory()->create(['user_id' => $user->id]);
        $ledger = app(\App\Services\LedgerService::class);
        $ledger->deposit($user->id, $wallet->currency_id, Wallet::TYPE_FUNDS, 9007199254740993, 'fixture-large');
        $ledger->withdrawal($user->id, $wallet->currency_id, Wallet::TYPE_FUNDS, 10, 'fixture-small');
        $url = '/api/admin/transactions?wallet_id='.$wallet->id.'&per_page=1';
        $first = $this->getJson($url)->assertOk()->assertJsonPath('data.0.amount', 10);
        $cursor = $first->json('links.next');
        $this->assertNotNull($cursor);
        $this->getJson($url.'&'.parse_url($cursor, PHP_URL_QUERY))->assertOk()
            ->assertJsonPath('data.0.amount', 9007199254740993)
            ->assertJsonPath('data.0.ledger_entry.balance_after_minor', 9007199254740993);
        $this->getJson($url.'&search=fixture-small&from=2000-01-01&to=2099-01-01')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($url.'&status=invalid')->assertUnprocessable();
    }

    public function test_admin_gets_not_found_for_missing_transaction(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/admin/transactions/999999')->assertNotFound();
    }
}
