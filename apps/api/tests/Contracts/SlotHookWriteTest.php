<?php

namespace Tests\Contracts;

use App\Jobs\ProcessRecordedEventJob;
use App\Jobs\ProjectSlotegratorTransactionToBetJob;
use App\Models\Currency;
use App\Models\Event;
use App\Models\Provider;
use App\Models\User;
use App\Models\Wallet;
use App\Services\LedgerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

class SlotHookWriteTest extends WriteContractCase
{
    private string $key;

    private bool $go;

    private Wallet $wallet;

    private array $base;

    private int $step = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->go = getenv('WRITE_TEST_TARGET') === 'go';
        $this->key = bin2hex(random_bytes(32));
        $user = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'USD', 'precision' => 2, 'is_enabled' => true]);
        $this->wallet = Wallet::create(['user_id' => $user->id, 'currency_id' => $currency->id, 'type' => 'funds']);
        $user->forceFill(['selected_wallet_id' => $this->wallet->id])->save();
        Provider::factory()->create(['name' => 'fixture', 'slug' => 'slotegrator', 'type' => 'game', 'is_active' => true, 'config' => ['slotegrator' => ['base_url' => 'http://simulator:8090', 'merchant_id' => 'fixture', 'merchant_key' => $this->key]]]);
        $this->base = ['player_id' => (string) $user->id, 'currency' => 'USD', 'game_uuid' => 'game', 'session_id' => 'fixture-session', 'round_id' => 'fixture-round'];
        DB::statement('CREATE TABLE game_receipts(seq bigserial,external_id text primary key,wallet_id bigint not null,request json not null,result json not null,reversed_by text)');
        DB::connection('slotegrator')->statement("CREATE TABLE projection_jobs(transaction_id bigint,phase text default 'processed',primary key(transaction_id,phase))");
        Queue::fake();
        \Illuminate\Support\Facades\Event::fake([\App\Events\AdminEventRecorded::class]);
        app(LedgerService::class)->deposit($user->id, $currency->id, 'funds', 1000, 'seed');
        $this->fakeDeliveries();
        Queue::fake([ProjectSlotegratorTransactionToBetJob::class, ProcessRecordedEventJob::class]);
    }

    private function deliver(array $p, string $nonce = '', bool $valid = true, int $offset = 0, bool $compare = true): array
    {
        $p += $this->base;
        $h = ['X-Merchant-Id' => 'fixture', 'X-Timestamp' => (string) (time() + $offset), 'X-Nonce' => $nonce ?: bin2hex(random_bytes(12))];
        $signed = $p + $h;
        ksort($signed);
        $h['X-Sign'] = hash_hmac('sha1', http_build_query($signed), $valid ? $this->key : bin2hex(random_bytes(32)));
        $res = $this->go ? Http::asForm()->withHeaders($h)->timeout(9)->post('http://write-pilot:8091/api/hooks/slotegrator', $p) : $this->withHeaders($h)->post('/api/hooks/slotegrator', $p);
        $this->assertSame(200, $res->status());
        $body = $res->json();
        DB::purge('pgsql');
        DB::purge('slotegrator');
        if (! $compare) {
            return $body;
        }
        $db = DB::connection('slotegrator');
        $this->recordResults('slot-hook-'.$this->step++, [
            'body' => $body, 'balance' => $this->wallet->fresh()->balance_minor,
            'nonces' => $db->table('slotegrator_nonces')->count(),
            'receipts' => $db->table('slotegrator_transactions')->orderBy('id')->get(['id', 'action', 'provider_transaction_id', 'status', 'ledger_entry_id', 'integrator_transaction_id', 'amount_minor', 'error_code']),
            'items' => $db->table('slotegrator_rollback_items')->orderBy('id')->get(['action', 'provider_transaction_id', 'status', 'amount_minor', 'ledger_entry_id']),
            'jobs' => $this->go ? $db->table('projection_jobs')->count() : Queue::pushed(ProjectSlotegratorTransactionToBetJob::class)->count(),
            'ledger' => DB::table('ledger_entries')->orderBy('id')->get(['transaction_id', 'amount_minor', 'direction', 'balance_before_minor', 'balance_after_minor']),
            'transactions' => DB::table('transactions')->orderBy('id')->get(['type', 'transaction_scope', 'idempotency_key', 'amount']),
            'events' => Event::orderBy('id')->get(['event_type', 'event_details', 'error_code', 'source', 'provider_name'])->toArray(),
            'intents' => $this->committedIntents(($body['error_code'] ?? null) === 'INSUFFICIENT_FUNDS'),
        ]);

        return $body;
    }

    public function test_authenticated_game_lifecycle(): void
    {
        $balance = ['action' => 'balance'];
        $this->assertSame('Invalid sign.', $this->deliver($balance, valid: false)['error_description']);
        $this->assertSame('Expired request timestamp.', $this->deliver($balance, offset: -120)['error_description']);
        $this->assertSame(10, $this->deliver($balance, 'once')['balance']);
        $this->assertSame('Duplicated nonce.', $this->deliver($balance, 'once')['error_description']);
        $bet = ['action' => 'bet', 'amount' => '2.35', 'type' => 'bet', 'transaction_id' => 'bet-1'];
        $this->assertSame('Invalid amount precision.', $this->deliver(['amount' => '0.001'] + $bet)['error_description']);
        $first = $this->deliver($bet);
        $this->assertSame(7.65, $first['balance'] ?? null);
        $this->assertSame($first, $this->deliver($bet));
        $win = ['action' => 'win', 'amount' => '1.55', 'type' => 'win', 'transaction_id' => 'win-1'];
        $this->assertSame(9.2, $this->deliver($win)['balance'] ?? null);
        $refund = ['action' => 'refund', 'amount' => '2.35', 'type' => 'refund', 'transaction_id' => 'refund-1', 'bet_transaction_id' => 'bet-1'];
        $this->assertSame(11.55, $this->deliver($refund)['balance'] ?? null);
        $rollback = ['action' => 'rollback', 'transaction_id' => 'rollback-1', 'type' => 'rollback', 'rollback_transactions' => [$win]];
        $this->assertSame(10, $this->deliver($rollback)['balance'] ?? null);
        $this->assertSame('INSUFFICIENT_FUNDS', $this->deliver(['transaction_id' => 'bet-2', 'amount' => '20.00'] + $bet)['error_code']);
        $this->assertSame(1000, $this->wallet->fresh()->balance_minor);
        $this->assertDatabaseCount('ledger_entries', 5);
    }

    public function test_retry_after_interrupted_projection(): void
    {
        $bet = ['action' => 'bet', 'amount' => '1.00', 'type' => 'bet', 'transaction_id' => 'retry'];
        if ($this->go) {
            DB::connection('slotegrator')->statement('ALTER TABLE projection_jobs ADD CONSTRAINT stop_projection CHECK(false)');
            $this->assertSame('INTERNAL_ERROR', $this->deliver($bet, compare: false)['error_code']);
            $this->assertSame(900, $this->wallet->fresh()->balance_minor);
            $this->assertSame('processing', DB::connection('slotegrator')->table('slotegrator_transactions')->value('status'));
            DB::connection('slotegrator')->statement('ALTER TABLE projection_jobs DROP CONSTRAINT stop_projection');
        } else {
            // The reference uses an extra signed read so both runs consume two nonces.
            $this->assertSame(10, $this->deliver(['action' => 'balance'], compare: false)['balance']);
        }
        $this->assertSame(9, $this->deliver($bet)['balance'] ?? null);
        $this->assertSame(900, $this->wallet->fresh()->balance_minor);
        $this->assertDatabaseCount('ledger_entries', 2);
        if ($this->go) {
            $this->assertSame('INTERNAL_ERROR', $this->deliver(['amount' => '1.01'] + $bet, compare: false)['error_code']);
            $this->assertSame(900, $this->wallet->fresh()->balance_minor);
        }
    }

    public function test_delayed_bet_resolves_refund(): void
    {
        $p = ['action' => 'refund', 'amount' => '1.20', 'type' => 'bet', 'transaction_id' => 'before', 'bet_transaction_id' => 'late'];
        $this->assertSame(10, $this->deliver($p)['balance'] ?? null);
        $this->assertSame('pending_resolution', DB::connection('slotegrator')->table('slotegrator_transactions')->value('status'));
        $bet = ['action' => 'bet', 'amount' => '1.20', 'type' => 'bet', 'transaction_id' => 'late'];
        $this->assertSame(8.8, $this->deliver($bet)['balance'] ?? null);
        $this->assertSame(1000, $this->wallet->fresh()->balance_minor);
        $this->assertSame(2, DB::connection('slotegrator')->table('slotegrator_transactions')->where('status', 'processed')->count());
        $this->assertDatabaseCount('ledger_entries', 3);
    }

    public function test_pinned_rate_for_game_and_refund(): void
    {
        $eur = Currency::factory()->create(['code' => 'EUR', 'precision' => 2, 'is_enabled' => true]);
        $pair = ['base_currency_id' => $eur->id, 'quote_currency_id' => $this->wallet->currency_id];
        \App\Models\ExchangeRate::create($pair + ['rate' => '0.5', 'fetched_at' => now()->subMinute()]);
        $this->assertSame(20, $this->deliver(['action' => 'balance', 'currency' => 'EUR'])['balance'] ?? null);
        $bet = ['action' => 'bet', 'currency' => 'EUR', 'amount' => '2.00', 'type' => 'bet', 'transaction_id' => 'fx-1'];
        $this->assertSame(18, $this->deliver($bet)['balance'] ?? null);
        $this->assertSame(900, $this->wallet->fresh()->balance_minor);
        \App\Models\ExchangeRate::create($pair + ['rate' => '1.0', 'fetched_at' => now()]);
        $win = ['action' => 'win', 'amount' => '1.00', 'type' => 'win', 'transaction_id' => 'fx-2', 'currency' => 'EUR'];
        $this->assertSame(9.5, $this->deliver($win)['balance'] ?? null);
        $this->assertSame(950, $this->wallet->fresh()->balance_minor);
        $refund = ['action' => 'refund', 'currency' => 'EUR', 'amount' => '2.00', 'type' => 'refund', 'transaction_id' => 'fx-3', 'bet_transaction_id' => 'fx-1'];
        $this->assertSame(10.5, $this->deliver($refund)['balance'] ?? null);
        $this->assertSame(1050, $this->wallet->fresh()->balance_minor);
    }
}
