<?php

namespace Tests\Contracts;

use App\Jobs\ProjectSlotegratorTransactionToBetJob;
use App\Models\Bet;
use App\Models\Currency;
use App\Models\Provider;
use App\Models\RankCurrencyXpRate;
use App\Models\RankXpEntry;
use App\Models\SlotegratorTransaction;
use App\Models\User;
use App\Models\UserRankProgress;
use App\Models\Wallet;
use App\Services\LedgerService;
use Tests\CatalogTestCase;

class RecoveryTest extends CatalogTestCase
{
    public function test_prepare_committed_recovery_fixtures(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'USDT', 'precision' => 6]);
        $wallet = Wallet::factory()->create(['type' => Wallet::TYPE_FUNDS, 'user_id' => $player->id, 'currency_id' => $currency->id]);
        $ledger = app(LedgerService::class);
        $ledger->deposit($player->id, $currency->id, Wallet::TYPE_FUNDS, 9007199254740993, 'restore-credit');
        $ledger->withdrawal($player->id, $currency->id, Wallet::TYPE_FUNDS, 101, 'restore-debit');
        $this->assertSame(9007199254740892, $wallet->refresh()->balance_minor);

        Provider::factory()->create(['slug' => Bet::PROVIDER_SLOTEGRATOR, 'type' => Provider::TYPE_GAME]);
        RankCurrencyXpRate::create(['currency_id' => $currency->id, 'xp_per_major_unit' => '10000.000000']);
        $source = SlotegratorTransaction::create([
            'player_id' => (string) $player->id, 'currency_code' => $currency->code,
            'action' => SlotegratorTransaction::ACTION_BET, 'status' => SlotegratorTransaction::STATUS_PROCESSED,
            'provider_transaction_id' => 'restore-fixture', 'amount_minor' => 101,
            'raw_amount' => '0.000101', 'request_payload' => ['finished' => true],
        ]);
        ProjectSlotegratorTransactionToBetJob::dispatchSync($source->id);
        $bet = Bet::sole();
        $this->assertTrue($bet->is_closed);
        $this->assertSame(101, RankXpEntry::sole()->awarded_wager_minor);
        $this->assertSame(1, UserRankProgress::sole()->lifetime_xp);
        $this->assertSame(1, SlotegratorTransaction::where('bet_id', $bet->id)->count());
    }
}
