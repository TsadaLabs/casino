<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Wallet;
use App\Services\LedgerService;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class AdminPlayerWalletLedgerTest extends CatalogTestCase
{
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
        $this->withToken($otherPlayer->createToken('fixture')->plainTextToken);

        $this->getJson('/api/admin/players/'.$player->id.'/wallets/'.$wallet->id.'/ledger-entries')
            ->assertForbidden();
    }

    public function test_admin_can_list_wallet_ledger_entries_with_filters_and_pagination(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $player = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'USD']);

        $wallet = Wallet::factory()->create([
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
        ]);
        $player->update(['selected_wallet_id' => $wallet->id]);
        $ledger = app(LedgerService::class);
        $credit = $this->travelTo(now()->parse('2026-03-20 10:00:00'), fn () => $ledger->deposit(
            $player->id, $currency->id, Wallet::TYPE_FUNDS, 1000, 'ledger-test-1', ['source' => 'test'],
        ))['entry'];
        $debit = $this->travelTo(now()->parse('2026-03-21 10:00:00'), fn () => $ledger->withdrawal(
            $player->id, $currency->id, Wallet::TYPE_FUNDS, 500, 'ledger-test-2', ['source' => 'test'],
        ))['entry'];

        $this->withToken($admin->createToken('fixture')->plainTextToken);

        $base = '/api/admin/players/'.$player->id;
        $this->getJson($base)->assertOk()->assertJsonPath('data.selected_wallet_id', $wallet->id);
        $this->getJson($base.'/wallets')->assertOk()->assertJsonPath('data.0.balance_minor', 500)->assertJsonPath('data.0.is_selected', false);
        $entries = $base.'/wallets/'.$wallet->id.'/ledger-entries';
        $this->getJson($entries.'?direction=wrong')->assertUnprocessable();
        $this->getJson($entries.'?from=2026-03-21&to=2026-03-20')->assertUnprocessable();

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
        $next = $this->getJson($entries.'?per_page=1&cursor='.$paginated->json('meta.next_cursor'))->assertOk()
            ->assertJsonPath('data.0.id', $credit->id)->assertJsonPath('data.0.balance_after_minor', 1000);
        $this->getJson($entries.'?per_page=1&cursor='.$next->json('meta.prev_cursor'))->assertOk()
            ->assertJsonPath('data.0.balance_after_minor', 500);
    }

    public function test_admin_gets_not_found_for_wallet_not_belonging_to_player(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $player = User::factory()->create(['role' => 'player']);
        $otherPlayer = User::factory()->create(['role' => 'player']);

        $wallet = Wallet::factory()->create([
            'user_id' => $otherPlayer->id,
        ]);

        $this->withToken($admin->createToken('fixture')->plainTextToken);

        $this->getJson('/api/admin/players/'.$player->id.'/wallets/'.$wallet->id.'/ledger-entries')
            ->assertNotFound();
    }
}
