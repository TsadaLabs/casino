<?php

namespace Tests\Contracts;

use App\Jobs\ProjectSlotegratorTransactionToBetJob;
use App\Models\Bet;
use App\Models\Currency;
use App\Models\Provider;
use App\Models\RankXpEntry;
use App\Models\SlotegratorTransaction;
use App\Models\User;
use App\Models\UserRankProgress;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

// Characterization only. A replay should keep the original closed bet and XP.
class BetReplayTest extends TestCase
{
    use RefreshAllDatabases;

    public function test_replaying_a_finished_bet_can_create_a_second_projection_and_award(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'USD', 'precision' => 2]);
        Provider::factory()->create(['slug' => 'slotegrator', 'type' => Provider::TYPE_GAME]);
        $row = SlotegratorTransaction::create(['action' => 'bet', 'status' => 'processed',
            'player_id' => (string) $player->id, 'currency_code' => $currency->code,
            'provider_transaction_id' => 'fixture-finished', 'amount_minor' => 500, 'request_payload' => ['finished' => true]]);
        ProjectSlotegratorTransactionToBetJob::dispatchSync($row->id);
        $first = $row->fresh()->bet_id;
        $this->assertTrue(Bet::findOrFail($first)->is_closed);
        $this->assertSame(5, UserRankProgress::sole()->lifetime_xp);
        ProjectSlotegratorTransactionToBetJob::dispatchSync($row->id);
        $this->assertNotSame($first, $row->fresh()->bet_id);
        $this->assertSame(2, Bet::count());
        $this->assertSame(2, RankXpEntry::count());
        $this->assertSame(10, UserRankProgress::sole()->lifetime_xp);
        $this->assertDatabaseCount('ledger_entries', 0);
    }
}
