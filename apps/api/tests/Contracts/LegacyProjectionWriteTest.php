<?php

namespace Tests\Contracts;

use App\Jobs\ProjectSlotegratorTransactionToBetJob;
use App\Models\Bet;
use App\Models\Currency;
use App\Models\Game;
use App\Models\Provider;
use App\Models\RankXpEntry;
use App\Models\Session;
use App\Models\SlotegratorGame;
use App\Models\SlotegratorTransaction;
use App\Models\User;
use App\Models\UserRankProgress;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class LegacyProjectionWriteTest extends WriteContractCase
{
    // Only closed synthetic fixtures with no other XP sources. Both
    // databases must remain quiescent throughout this rehearsal.
    private function verifyGroup(Bet $bet, Collection $rows, ?string $currency): ?string
    {
        if (! $bet->session_id && $rows->count() !== 1) {
            return 'multiple sources';
        }
        if ($rows->contains('status', 'pending_resolution')) {
            return 'pending';
        }
        $last = $rows->last();
        if (! $bet->is_closed || $bet->status !== 'closed' || ! $bet->closed_at) {
            return 'unsupported projection';
        }
        $finished = $last->request_payload['finished'] ?? false;
        if ($bet->close_reason === 'timeout') {
            if ($finished !== false || $bet->has_final_flag || ! $last->created_at
                || ! $last->created_at->lt($bet->closed_at->copy()->subSeconds(600))
                || ! $bet->last_transaction_at?->equalTo($last->created_at)
                || ! $bet->started_at?->equalTo($rows->first()->created_at)
                || $bet->closed_at->isFuture()) {
                return 'inconsistent timeout';
            }
        } elseif ($bet->close_reason !== 'provider_finished' || $finished !== true || ! $bet->has_final_flag) {
            return 'unsupported projection';
        }
        $uuid = null;
        if ($bet->session_id) {
            $session = Session::find($bet->session_id);
            $uuid = $rows->first()->game_uuid;
            if (! $session || ! $uuid || $session->user_id !== $bet->player_id || $session->currency_id !== $bet->currency_id
                || $session->game_id !== $bet->game_id || $session->status !== 'success' || $session->session_type !== 'real'
                || ! SlotegratorGame::where('uuid', $uuid)->where('game_id', $bet->game_id)->exists()) {
                return 'inconsistent session';
            }
        } elseif ($bet->game_id !== null) {
            return 'unsupported projection';
        }
        $wager = $payout = 0;
        $previous = null;
        foreach ($rows as $row) {
            if (! $row->created_at || ($previous && $row->created_at->lt($previous))) {
                return 'inconsistent chronology';
            }
            $previous = $row->created_at;
            if ($row->status !== 'processed' || ! in_array($row->action, ['bet', 'win', 'refund'], true)
                || ($row->id !== $rows->last()->id && ($row->request_payload['finished'] ?? false) !== false)) {
                return 'unsupported projection';
            }
            if ((string) $bet->player_id !== $row->player_id || ! $currency || $currency !== $row->currency_code
                || $row->game_uuid !== $uuid || $row->session_id !== ($bet->session_id ? (string) $bet->session_id : null)
                || $row->amount_minor === null || $row->amount_minor < 0) {
                return 'inconsistent source';
            }
            if ($row->action === 'bet') {
                $wager += $row->amount_minor;
            } else {
                $payout += $row->amount_minor;
            }
        }
        if ($wager <= 0 || $wager !== $bet->bet_minor || $payout !== $bet->payout_minor) {
            return 'inconsistent source';
        }

        return null;
    }

    private function importSnapshot(): string
    {
        $sources = SlotegratorTransaction::whereIn('action', ['bet', 'win', 'refund', 'rollback'])
            ->orderBy('id')->get();
        $provider = Provider::where('slug', Bet::PROVIDER_SLOTEGRATOR)->where('type', Provider::TYPE_GAME)->sole();

        return DB::transaction(function () use ($sources, $provider) {
            $bets = Bet::where('provider_id', $provider->id)->lockForUpdate()->get()->keyBy('id');
            $existing = DB::table('game_bet_links')->lockForUpdate()->pluck('bet_id', 'transaction_id');
            $awards = RankXpEntry::whereIn('bet_id', $bets->keys())->get()->keyBy('bet_id');
            $codes = Currency::pluck('code', 'id');
            $groups = $sources->groupBy('bet_id');
            $insert = [];
            $xp = [];
            foreach ($groups as $id => $rows) {
                $bet = $bets->get($id);
                if (! $bet) {
                    return 'missing link';
                }
                if ($problem = $this->verifyGroup($bet, $rows, $codes->get($bet->currency_id))) {
                    return $problem;
                }
                $entry = $awards->get($bet->id);
                if (! $entry || $entry->user_id !== $bet->player_id || $entry->currency_id !== $bet->currency_id
                    || $entry->source_type !== 'bet' || $entry->source_id !== $bet->id || $entry->awarded_wager_minor !== $bet->bet_minor) {
                    return 'inconsistent award';
                }
                $xp[$bet->player_id] = ($xp[$bet->player_id] ?? 0) + $entry->xp_delta;
                foreach ($rows as $row) {
                    if ($existing->has($row->id)) {
                        if ($existing->pull($row->id) !== $bet->id) {
                            return 'conflicting pointer';
                        }
                    } else {
                        $insert[] = ['transaction_id' => $row->id, 'bet_id' => $bet->id];
                    }
                }
            }
            if ($existing->isNotEmpty() || $groups->count() !== $bets->count()) {
                return 'orphan';
            }
            $progress = UserRankProgress::whereIn('user_id', array_keys($xp))->pluck('lifetime_xp', 'user_id');
            foreach ($xp as $user => $expected) {
                if ($progress->get($user) !== $expected) {
                    return 'inconsistent progress';
                }
            }
            if ($insert === []) {
                return 'unchanged';
            }
            DB::table('game_bet_links')->insert($insert);

            return 'imported';
        });
    }

    public function test_import_timeout_and_delayed_delivery_preserve_the_original_award(): void
    {
        DB::statement('CREATE TABLE game_bet_links (transaction_id bigint PRIMARY KEY, bet_id bigint NOT NULL REFERENCES bets(id))');
        $player = User::factory()->create(['role' => 'player']);
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        Currency::factory()->create(['code' => 'USD', 'precision' => 2]);
        Provider::factory()->create(['slug' => Bet::PROVIDER_SLOTEGRATOR, 'type' => Provider::TYPE_GAME]);
        $make = fn ($key, $amount) => SlotegratorTransaction::create(['action' => 'bet', 'status' => 'processed',
            'player_id' => (string) $player->id, 'currency_code' => 'USD', 'provider_transaction_id' => $key,
            'amount_minor' => $amount, 'request_payload' => ['finished' => false]]);
        $row = $this->travelTo(now()->subMinutes(30), fn () => $make('legacy-timeout', 500));
        ProjectSlotegratorTransactionToBetJob::dispatchSync($row->id);
        $bet = Bet::sole();
        $this->assertSame('timeout', $bet->close_reason);
        $closed = $bet->closed_at;
        $bet->update(['closed_at' => $row->created_at->copy()->addSeconds(600)]);
        $this->assertSame('inconsistent timeout', $this->importSnapshot());
        $bet->update(['closed_at' => $closed]);
        $row->update(['request_payload' => ['finished' => true]]);
        $this->assertSame('inconsistent timeout', $this->importSnapshot());
        $row->update(['request_payload' => ['finished' => false]]);
        $this->assertDatabaseCount('game_bet_links', 0);
        $this->assertSame('imported', $this->importSnapshot());
        $this->assertSame('unchanged', $this->importSnapshot());

        if (getenv('WRITE_TEST_TARGET') === 'go') {
            $client = Http::acceptJson()->withoutRedirecting()->timeout(8)->withToken($admin->createToken('fixture')->plainTextToken);
            $url = 'http://write-pilot:8091/contracts/project-transactions/';
            $this->assertSame(204, $client->post($url.$row->id)->status());
            $row->update(['amount_minor' => 1000]);
            $this->assertSame(409, $client->post($url.$row->id)->status());
            $row->update(['amount_minor' => 500]);
            $this->assertSame(204, $client->post($url.$row->id)->status());
        }
        $this->assertSame('unchanged', $this->importSnapshot());
        $this->assertTrue($closed->equalTo($bet->fresh()->closed_at));
        $this->assertSame($bet->id, $row->fresh()->bet_id);
        $this->assertSame(5, UserRankProgress::sole()->lifetime_xp);
        $this->assertSame(5, RankXpEntry::sole()->xp_delta);
        $this->recordResults('legacy-timeout', ['bet' => $bet->fresh()->only(['id', 'status', 'bet_minor', 'payout_minor', 'close_reason']),
            'link' => $row->fresh()->bet_id, 'xp' => RankXpEntry::sole()->xp_delta]);

        if (getenv('WRITE_TEST_TARGET') === 'go') {
            $delayed = $this->travelTo(now()->subMinutes(15), fn () => $make('legacy-delayed', 900));
            $new = $make('legacy-new', 200);
            $this->assertSame(204, $client->post($url.$new->id)->status());
            $this->assertSame(409, $client->post($url.$delayed->id)->status());
            $this->assertNull($delayed->fresh()->bet_id);
            $this->assertSame(204, $client->post($url.$row->id)->status());
            $this->assertSame($bet->id, $row->fresh()->bet_id);
            $this->assertSame(200, Bet::findOrFail($new->fresh()->bet_id)->bet_minor);
            $this->assertSame(7, UserRankProgress::sole()->lifetime_xp);
            $this->assertDatabaseCount('game_bet_links', 2);
            $this->assertDatabaseCount('ledger_entries', 0);
        }
    }

    public function test_closed_laravel_bets_can_be_handed_off_once_without_awarding_again(): void
    {
        DB::statement('CREATE TABLE game_bet_links (transaction_id bigint PRIMARY KEY, bet_id bigint NOT NULL REFERENCES bets(id))');
        $player = User::factory()->create(['role' => 'player']);
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $currency = Currency::factory()->create(['code' => 'USD', 'precision' => 2]);
        Provider::factory()->create(['slug' => Bet::PROVIDER_SLOTEGRATOR, 'type' => Provider::TYPE_GAME]);
        $rows = [];
        foreach ([500, 200] as $amount) {
            $source = SlotegratorTransaction::create(['action' => 'bet', 'status' => 'processed',
                'player_id' => (string) $player->id, 'currency_code' => $currency->code,
                'provider_transaction_id' => 'legacy-'.$amount, 'amount_minor' => $amount, 'request_payload' => ['finished' => true]]);
            ProjectSlotegratorTransactionToBetJob::dispatchSync($source->id);
            $rows[] = $source->fresh();
        }
        [$first, $last] = $rows;
        $original = $last->bet_id;
        $last->update(['bet_id' => null]);
        $this->assertSame('missing link', $this->importSnapshot());
        $last->update(['bet_id' => $first->bet_id]);
        $this->assertSame('multiple sources', $this->importSnapshot());
        $last->update(['bet_id' => $original, 'amount_minor' => 201]);
        $this->assertSame('inconsistent source', $this->importSnapshot());
        $last->update(['amount_minor' => 200]);
        $this->assertDatabaseCount('game_bet_links', 0);
        $last->update(['action' => 'balance']);
        $this->assertSame('orphan', $this->importSnapshot());
        $this->assertDatabaseCount('game_bet_links', 0);
        $last->update(['action' => 'bet']);
        $this->assertSame('imported', $this->importSnapshot());
        $this->assertSame('unchanged', $this->importSnapshot());
        $this->assertSame(7, UserRankProgress::sole()->lifetime_xp);
        $last->update(['bet_id' => $first->bet_id]);
        $first->update(['bet_id' => $original, 'amount_minor' => 200]);
        $this->assertSame('conflicting pointer', $this->importSnapshot());
        $first->update(['bet_id' => $last->bet_id, 'amount_minor' => 500]);
        $last->update(['bet_id' => $original]);
        if (getenv('WRITE_TEST_TARGET') === 'go') {
            $client = Http::acceptJson()->withoutRedirecting()->timeout(8)->withToken($admin->createToken('fixture')->plainTextToken);
            foreach ($rows as $row) {
                $this->assertSame(204, $client->post('http://write-pilot:8091/contracts/project-transactions/'.$row->id)->status());
            }
        }
        $this->assertSame('unchanged', $this->importSnapshot());
        $this->assertSame(7, UserRankProgress::sole()->lifetime_xp);
        $this->assertDatabaseCount('bets', 2);
        $this->assertDatabaseCount('rank_xp_entries', 2);
        $this->assertDatabaseCount('ledger_entries', 0);
        $this->recordResults('legacy', [
            'links' => DB::table('game_bet_links')->orderBy('transaction_id')->pluck('bet_id', 'transaction_id')->all(),
            'sources' => SlotegratorTransaction::orderBy('id')->pluck('bet_id', 'id')->all(),
            'awards' => RankXpEntry::orderBy('bet_id')->pluck('xp_delta', 'bet_id')->all(),
        ]);
    }

    public function test_grouped_sources_require_resolved_refunds_and_matching_totals_before_import(): void
    {
        DB::statement('CREATE TABLE game_bet_links (transaction_id bigint PRIMARY KEY, bet_id bigint NOT NULL REFERENCES bets(id))');
        $player = User::factory()->create(['role' => 'player']);
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $currency = Currency::factory()->create(['code' => 'USD', 'precision' => 2]);
        $provider = Provider::factory()->create(['slug' => Bet::PROVIDER_SLOTEGRATOR, 'type' => Provider::TYPE_GAME]);
        $game = Game::factory()->create(['provider_id' => $provider->id]);
        SlotegratorGame::create(['uuid' => 'legacy-game', 'name' => 'Fixture', 'game_id' => $game->id, 'is_active' => true]);
        $session = Session::create(['user_id' => $player->id, 'currency_id' => $currency->id,
            'game_id' => $game->id, 'session_type' => 'real', 'redirect_url' => 'https://fixture.example.test/', 'status' => 'success']);
        foreach ([['bet', 155], ['bet', 545], ['win', 35], ['refund', 100]] as $i => [$action, $amount]) {
            $source = SlotegratorTransaction::create(['action' => $action, 'status' => $action === 'refund' ? 'pending_resolution' : 'processed',
                'player_id' => (string) $player->id, 'currency_code' => $currency->code, 'game_uuid' => 'legacy-game',
                'session_id' => (string) $session->id, 'provider_transaction_id' => 'legacy-group-'.$i,
                'amount_minor' => $amount, 'request_payload' => ['finished' => $action === 'refund']]);
            ProjectSlotegratorTransactionToBetJob::dispatchSync($source->id);
        }
        $this->assertSame('pending', $this->importSnapshot());
        $this->assertSame(35, Bet::sole()->payout_minor);
        $source->update(['status' => 'processed']);
        ProjectSlotegratorTransactionToBetJob::dispatchSync($source->id);
        $source->update(['amount_minor' => 101]);
        $this->assertSame('inconsistent source', $this->importSnapshot());
        $source->update(['amount_minor' => 100]);
        $session->update(['user_id' => $admin->id]);
        $this->assertSame('inconsistent session', $this->importSnapshot());
        $session->update(['user_id' => $player->id]);
        $this->assertDatabaseCount('game_bet_links', 0);
        $this->assertSame('imported', $this->importSnapshot());
        $this->assertSame('unchanged', $this->importSnapshot());
        $this->assertDatabaseCount('game_bet_links', 4);
        if (getenv('WRITE_TEST_TARGET') === 'go') {
            $client = Http::acceptJson()->withoutRedirecting()->timeout(8)->withToken($admin->createToken('fixture')->plainTextToken);
            foreach (SlotegratorTransaction::orderByDesc('id')->pluck('id') as $id) {
                $this->assertSame(204, $client->post('http://write-pilot:8091/contracts/project-transactions/'.$id)->status());
            }
        }
        $this->assertSame('unchanged', $this->importSnapshot());
        $bet = Bet::sole();
        $this->assertSame(700, $bet->bet_minor);
        $this->assertSame(135, $bet->payout_minor);
        $this->assertSame(7, UserRankProgress::sole()->lifetime_xp);
        $this->assertSame(7, RankXpEntry::sole()->xp_delta);
        $this->assertDatabaseCount('ledger_entries', 0);
        $this->recordResults('legacy-group', [
            'links' => DB::table('game_bet_links')->orderBy('transaction_id')->pluck('bet_id', 'transaction_id')->all(),
            'sources' => SlotegratorTransaction::orderBy('id')->pluck('bet_id', 'id')->all(),
            'bet' => $bet->only(['status', 'close_reason', 'bet_minor', 'payout_minor', 'game_id', 'session_id']),
            'award' => RankXpEntry::sole()->only(['bet_id', 'xp_delta', 'awarded_wager_minor', 'meta']),
        ]);
    }
}
