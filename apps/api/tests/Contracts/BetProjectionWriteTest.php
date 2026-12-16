<?php

namespace Tests\Contracts;

use App\Jobs\ProjectSlotegratorTransactionToBetJob;
use App\Models\Bet;
use App\Models\Currency;
use App\Models\Game;
use App\Models\Provider;
use App\Models\RankCurrencyXpRate;
use App\Models\RankXpEntry;
use App\Models\Session;
use App\Models\SlotegratorGame;
use App\Models\SlotegratorTransaction;
use App\Models\User;
use App\Models\UserRankProgress;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class BetProjectionWriteTest extends WriteContractCase
{
    private const URL = 'http://write-pilot:8091/contracts/project-transactions/';

    private function project(string $token, int $id, string $step): void
    {
        if (getenv('WRITE_TEST_TARGET') === 'go') {
            $response = Http::acceptJson()->withoutRedirecting()->timeout(8)->withToken($token)->post(self::URL.$id);
            $this->assertSame(204, $response->status(), $step);
        } else {
            ProjectSlotegratorTransactionToBetJob::dispatchSync($id);
        }
        DB::purge('pgsql');
        DB::purge('slotegrator');
        $bets = Bet::orderBy('id')->get()->map(fn ($row) => [
            $row->except(['created_at', 'updated_at', 'started_at', 'last_transaction_at', 'closed_at']),
            $row->started_at !== null, $row->last_transaction_at !== null, $row->closed_at !== null,
        ])->all();
        $links = SlotegratorTransaction::orderBy('id')->pluck('bet_id', 'id')->all();
        $entries = RankXpEntry::orderBy('id')->get()->makeHidden(['created_at', 'updated_at'])->toArray();
        $progress = UserRankProgress::orderBy('user_id')->get(['user_id', 'rank_id', 'lifetime_xp'])->toArray();
        $this->recordResults('bet-'.$step, compact('bets', 'links', 'entries', 'progress'));
    }

    public function test_bet_projection_and_rank_progress_across_connections(): void
    {
        DB::statement('CREATE TABLE game_bet_links (transaction_id bigint PRIMARY KEY, bet_id bigint NOT NULL REFERENCES bets(id))');
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $token = $admin->createToken('fixture')->plainTextToken;
        $player = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'USD', 'precision' => 2]);
        RankCurrencyXpRate::create(['currency_id' => $currency->id, 'xp_per_major_unit' => '2.500000']);
        Provider::factory()->create(['slug' => 'slotegrator', 'type' => Provider::TYPE_GAME]);
        $game = Game::factory()->create();
        SlotegratorGame::create(['uuid' => 'fixture-game', 'name' => 'Fixture', 'game_id' => $game->id, 'is_active' => true]);
        $session = Session::create(['user_id' => $player->id, 'currency_id' => $currency->id,
            'game_id' => $game->id, 'session_type' => 'real', 'redirect_url' => 'https://fixture.example.test/', 'status' => 'success']);
        $make = fn ($key, $action, $amount, $status = 'processed', $finished = false) => SlotegratorTransaction::create([
            'player_id' => (string) $player->id, 'currency_code' => $currency->code, 'game_uuid' => 'fixture-game',
            'session_id' => (string) $session->id, 'amount_minor' => $amount, 'action' => $action,
            'provider_transaction_id' => $key, 'status' => $status, 'request_payload' => ['finished' => $finished],
        ]);

        $this->project($token, 999999, 'missing');
        $this->project($token, $make('balance', 'balance', 0)->id, 'ignored');
        $first = $make('first', 'bet', 155);
        $this->project($token, $first->id, 'first');
        $this->project($token, $first->id, 'replay-open');
        $this->assertSame(3, UserRankProgress::sole()->lifetime_xp);
        $this->project($token, $make('second', 'bet', 39845)->id, 'second');
        $this->assertSame(1000, UserRankProgress::sole()->lifetime_xp);
        $this->assertSame('silver', UserRankProgress::sole()->rank->code);
        $this->project($token, $make('win', 'win', 250)->id, 'win');
        $this->project($token, $make('rollback', 'rollback', 50)->id, 'rollback');
        $this->project($token, $make('failed', 'bet', 123, 'failed')->id, 'failed');
        $last = $make('refund', 'refund', 100, 'pending_resolution', 'yes');
        $this->project($token, $last->id, 'pending');
        $this->assertSame('pending_resolution', Bet::sole()->status);
        $last->update(['status' => 'processed']);
        $this->project($token, $last->id, 'closed');
        $bet = Bet::sole();
        $this->assertSame('provider_finished', $bet->close_reason);
        $this->assertSame(40000, $bet->bet_minor);
        $this->assertSame(350, $bet->payout_minor);
        $this->assertSame($session->id, $bet->session_id);
        $this->assertSame($game->id, $bet->game_id);

        $old = $this->travelTo(now()->subMinutes(20), fn () => $make('timeout', 'bet', 200));
        $this->project($token, $old->id, 'timeout');
        $this->assertSame('timeout', Bet::findOrFail($old->fresh()->bet_id)->close_reason);
        $this->assertSame(1005, UserRankProgress::sole()->lifetime_xp);
        $this->assertDatabaseCount('ledger_entries', 0);

        if (getenv('WRITE_TEST_TARGET') === 'go') {
            $this->verifyConflicts($token, $first, $last);
            $this->verifyRecovery($token, $player, $make('recovery', 'bet', 500, 'processed', true));
        }
    }

    private function verifyConflicts(string $token, SlotegratorTransaction $first, SlotegratorTransaction $last): void
    {
        $other = User::factory()->create(['role' => 'player']);
        $client = Http::acceptJson()->withoutRedirecting()->timeout(8)->withToken($token);
        $owner = $first->player_id;
        $first->update(['player_id' => (string) $other->id]);
        $this->assertSame(409, $client->post(self::URL.$first->id)->status());
        $this->assertSame(409, $client->post(self::URL.$last->id)->status());
        $first->update(['player_id' => $owner]);
        $original = $last->fresh()->bet_id;
        $last->update(['bet_id' => Bet::max('id')]);
        $this->assertSame(409, $client->post(self::URL.$last->id)->status());
        $last->update(['bet_id' => $original]);
        $this->assertSame(2, Bet::count());
        $this->assertSame(2, RankXpEntry::count());
        $this->assertSame(1005, UserRankProgress::sole()->lifetime_xp);
    }

    private function verifyRecovery(string $token, User $player, SlotegratorTransaction $row): void
    {
        $url = self::URL.$row->id;
        $this->assertSame(401, Http::acceptJson()->withoutRedirecting()->post($url)->status());
        $this->assertSame(403, Http::acceptJson()->withoutRedirecting()->withToken($player->createToken('fixture')->plainTextToken)->post($url)->status());
        DB::statement('ALTER TABLE rank_xp_entries ADD CONSTRAINT test_failure CHECK (xp_delta = 0) NOT VALID');
        $this->assertSame(500, Http::acceptJson()->withoutRedirecting()->withToken($token)->post($url)->status());
        $this->assertDatabaseMissing('game_bet_links', ['transaction_id' => $row->id]);
        $this->assertNull($row->fresh()->bet_id);
        $this->assertSame(2, Bet::count());
        $this->assertSame(1005, UserRankProgress::sole()->lifetime_xp);
        DB::statement('ALTER TABLE rank_xp_entries DROP CONSTRAINT test_failure');
        $db = DB::connection('slotegrator');
        $db->statement('ALTER TABLE slotegrator_transactions ADD CONSTRAINT test_failure CHECK (bet_id IS NULL) NOT VALID');
        $this->assertSame(500, Http::acceptJson()->withoutRedirecting()->withToken($token)->post($url)->status());
        $this->assertNull($row->fresh()->bet_id);
        $this->assertSame(3, Bet::count());
        $this->assertSame(1017, UserRankProgress::sole()->lifetime_xp);
        $db->statement('ALTER TABLE slotegrator_transactions DROP CONSTRAINT test_failure');
        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn () => $pool->acceptJson()->timeout(8)->withoutRedirecting()->withToken($token)->post($url),
            range(1, 4)
        ));
        foreach ($responses as $response) {
            $this->assertSame(204, $response->status());
        }
        $this->assertSame(3, Bet::count());
        $this->assertSame(3, RankXpEntry::count());
        $this->assertSame(1017, UserRankProgress::sole()->lifetime_xp);
        $this->assertSame(Bet::max('id'), $row->fresh()->bet_id);
        $this->assertDatabaseCount('ledger_entries', 0);
    }
}
