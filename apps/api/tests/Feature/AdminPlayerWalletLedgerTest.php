<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\LedgerEntry;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Carbon\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class AdminPlayerWalletLedgerTest extends TestCase
{
    use RefreshAllDatabases;

    public function test_guest_cannot_access_player_wallet_ledger_entries(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $wallet = Wallet::factory()->create(['user_id' => $player->id]);

        $this->getJson('/api/admin/players/'.$player->id.'/wallets/'.$wallet->id.'/ledger-entries')
            ->assertUnauthorized();
    }

    public function test_non_admin_cannot_access_player_wallet_ledger_entries(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $wallet = Wallet::factory()->create(['user_id' => $player->id]);

        $otherPlayer = User::factory()->create(['role' => 'player']);
        Sanctum::actingAs($otherPlayer);

        $this->getJson('/api/admin/players/'.$player->id.'/wallets/'.$wallet->id.'/ledger-entries')
            ->assertForbidden();
    }

    public function test_admin_can_list_wallet_ledger_entries_with_filters_and_pagination(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $player = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'USD']);

        $wallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 100000,
        ]);

        $firstTx = Transaction::query()->create([
            'user_id' => $player->id,
            'wallet_id' => $wallet->id,
            'currency_id' => $currency->id,
            'type' => Transaction::TYPE_DEPOSIT,
            'status' => Transaction::STATUS_CONFIRMED,
            'amount' => 1000,
            'idempotency_key' => 'ledger-test-1',
        ]);

        $secondTx = Transaction::query()->create([
            'user_id' => $player->id,
            'wallet_id' => $wallet->id,
            'currency_id' => $currency->id,
            'type' => Transaction::TYPE_WITHDRAWAL,
            'status' => Transaction::STATUS_CONFIRMED,
            'amount' => 500,
            'idempotency_key' => 'ledger-test-2',
        ]);

        $credit = LedgerEntry::query()->create([
            'wallet_id' => $wallet->id,
            'transaction_id' => $firstTx->id,
            'direction' => LedgerEntry::DIRECTION_CREDIT,
            'amount_minor' => 1000,
            'balance_before_minor' => 100000,
            'balance_after_minor' => 101000,
            'currency_id' => $currency->id,
            'meta' => ['source' => 'test'],
        ]);
        $credit->forceFill([
            'created_at' => Carbon::parse('2026-03-20 10:00:00'),
            'updated_at' => Carbon::parse('2026-03-20 10:00:00'),
        ])->save();

        $debit = LedgerEntry::query()->create([
            'wallet_id' => $wallet->id,
            'transaction_id' => $secondTx->id,
            'direction' => LedgerEntry::DIRECTION_DEBIT,
            'amount_minor' => 500,
            'balance_before_minor' => 101000,
            'balance_after_minor' => 100500,
            'currency_id' => $currency->id,
            'meta' => ['source' => 'test'],
        ]);
        $debit->forceFill([
            'created_at' => Carbon::parse('2026-03-21 10:00:00'),
            'updated_at' => Carbon::parse('2026-03-21 10:00:00'),
        ])->save();

        Sanctum::actingAs($admin);

        $filtered = $this->getJson('/api/admin/players/'.$player->id.'/wallets/'.$wallet->id.'/ledger-entries?direction=credit&from=2026-03-20&to=2026-03-20&per_page=1');

        $filtered->assertOk();
        $filtered->assertJsonCount(1, 'data');
        $filtered->assertJsonPath('data.0.id', $credit->id);
        $filtered->assertJsonPath('data.0.direction', LedgerEntry::DIRECTION_CREDIT);
        $filtered->assertJsonPath('data.0.currency.code', 'USD');

        $paginated = $this->getJson('/api/admin/players/'.$player->id.'/wallets/'.$wallet->id.'/ledger-entries?per_page=1');

        $paginated->assertOk();
        $paginated->assertJsonCount(1, 'data');
        $paginated->assertJsonPath('data.0.id', $debit->id);
        $this->assertNotNull(data_get($paginated->json(), 'meta.next_cursor'));
    }

    public function test_admin_gets_not_found_for_wallet_not_belonging_to_player(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $player = User::factory()->create(['role' => 'player']);
        $otherPlayer = User::factory()->create(['role' => 'player']);

        $wallet = Wallet::factory()->create([
            'user_id' => $otherPlayer->id,
        ]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/players/'.$player->id.'/wallets/'.$wallet->id.'/ledger-entries')
            ->assertNotFound();
    }
}
