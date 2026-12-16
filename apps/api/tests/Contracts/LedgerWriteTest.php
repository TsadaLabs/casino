<?php

namespace Tests\Contracts;

use App\Exceptions\LedgerOperationException;
use App\Models\Currency;
use App\Models\Event;
use App\Models\LedgerEntry;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Services\LedgerService;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class LedgerWriteTest extends WriteContractCase
{
    private const URL = 'http://write-pilot:8091/contracts/ledger-fixtures/';

    private function fixture(Wallet $wallet, string $kind, int $amount, string $key, string $scope = 'cash'): int
    {
        return DB::table('contract_postings')->insertGetId([
            'wallet_id' => $wallet->id, 'owner_id' => $wallet->user_id, 'currency_id' => $wallet->currency_id, 'wallet_type' => $wallet->type,
            'kind' => $kind, 'amount' => $amount, 'request_key' => $key, 'scope' => $scope,
        ]);
    }

    private function postFixture(string $token, int $id): array
    {
        if (getenv('WRITE_TEST_TARGET') === 'go') {
            $response = Http::acceptJson()->withoutRedirecting()->timeout(6)->withToken($token)->post(self::URL.$id);
            $this->assertContains($response->status(), [200, 422]);

            return $response->json();
        }
        $f = DB::table('contract_postings')->where('id', $id)->first();
        $ledger = app(LedgerService::class);
        $meta = ['provider' => 'fixture', 'internal' => 'test-only'];
        try {
            $result = match ($f->kind) {
                'deposit' => $ledger->deposit($f->owner_id, $f->currency_id, $f->wallet_type, $f->amount, $f->request_key, $meta, $f->scope),
                'withdrawal' => $ledger->withdrawal($f->owner_id, $f->currency_id, $f->wallet_type, $f->amount, $f->request_key, $meta, $f->scope, walletId: $f->wallet_id),
                'bonus_issue' => $ledger->postCustom($f->owner_id, $f->currency_id, $f->wallet_type, $f->kind, 'credit', $f->amount, $f->request_key, $meta,
                    referenceType: 'fixture', referenceId: $id, entryType: $f->kind, transactionScope: $f->scope),
            };

            return [
                'transaction_id' => $result['transaction']->id, 'entry_id' => $result['entry']->id,
                'balance_after_minor' => $result['balance_after_minor'], 'idempotent_replay' => $result['idempotent_replay'],
            ];
        } catch (LedgerOperationException $e) {
            return ['error' => $e->errorCode()];
        }
    }

    private function compareState(string $step, array $response): void
    {
        DB::purge('pgsql');
        $hide = ['created_at', 'updated_at'];
        $wallets = Wallet::orderBy('id')->get(['id', 'type', 'balance_minor'])->toArray();
        $transactions = Transaction::orderBy('id')->get()->makeHidden($hide)->toArray();
        $entries = LedgerEntry::orderBy('id')->get()->makeHidden($hide)->toArray();
        $audit = Event::orderBy('id')->get(['user_id', 'source', 'event_type', 'event_details'])->toArray();
        $this->recordResults('ledger-'.$step, compact('response', 'wallets', 'transactions', 'entries', 'audit'));
    }

    public function test_postings_are_atomic_scoped_and_repeatable_across_cash_and_bonus(): void
    {
        $this->fakeDeliveries();
        DB::statement('CREATE TABLE contract_postings (id bigserial PRIMARY KEY, wallet_id bigint, owner_id bigint, currency_id bigint,
            wallet_type text, kind text, amount bigint, request_key text, scope text)');
        $player = User::factory()->create(['role' => 'player']);
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $token = $admin->createToken('fixture')->plainTextToken;
        $currency = Currency::factory()->create(['code' => 'USDT', 'precision' => 6]);
        $keys = ['user_id' => $player->id, 'currency_id' => $currency->id];
        $cash = Wallet::factory()->create(['type' => Wallet::TYPE_FUNDS] + $keys);
        $bonus = Wallet::factory()->create(['type' => Wallet::TYPE_BONUS] + $keys);
        $fund = $this->fixture($cash, 'deposit', 9007199254740993, 'shared');
        $debit = $this->fixture($cash, 'withdrawal', 300, 'shared');
        $scoped = $this->fixture($cash, 'deposit', 2, 'shared', 'adjustment');
        $award = $this->fixture($bonus, 'bonus_issue', 150, 'shared', 'bonus');
        $overdraw = $this->fixture($bonus, 'withdrawal', 151, 'overdraw', 'bonus');
        $other = $this->fixture($cash, 'withdrawal', 1, 'other');
        DB::table('contract_postings')->where('id', $other)->update(['owner_id' => $admin->id]);
        foreach ([$fund, $debit, $scoped, $award, $fund, $debit, $award] as $i => $fixture) {
            $result = $this->postFixture($token, $fixture);
            $this->assertSame($i >= 4, $result['idempotent_replay']);
            if ($fixture === $fund) {
                $this->assertSame(9007199254740993, $result['balance_after_minor']);
            }
            $this->compareState('success-'.$i, $result);
        }
        $this->recordResults('ledger-intents', ['deliveries' => $this->deliveryIntents()]);
        foreach ([$other => 'WALLET_NOT_FOUND', $overdraw => 'INSUFFICIENT_FUNDS'] as $fixture => $expected) {
            $result = $this->postFixture($token, $fixture);
            $this->assertSame($expected, $result['error']);
            $this->compareState($expected, $result);
        }
        $this->assertSame(9007199254740695, $cash->fresh()->balance_minor);
        $this->assertSame(150, $bonus->fresh()->balance_minor);
        $this->assertDatabaseCount('events', 4);
        $this->assertDatabaseCount('transactions', 4);
        $this->assertDatabaseCount('ledger_entries', 4);

        if (getenv('WRITE_TEST_TARGET') === 'go') {
            $race = $this->fixture($bonus, 'withdrawal', 90, 'race-a', 'bonus');
            $different = $this->fixture($bonus, 'withdrawal', 90, 'race-b', 'bonus');
            $this->assertSame(403, Http::acceptJson()->withToken($player->createToken('fixture')->plainTextToken)->post(self::URL.$race)->status());
            $this->assertSame(401, Http::acceptJson()->post(self::URL.$race)->status());
            // Force a late failure after the ledger write but before commit.
            DB::statement("ALTER TABLE event_deliveries ADD CONSTRAINT fixture_failure CHECK (kind <> 'rules') NOT VALID");
            $this->assertSame(500, Http::acceptJson()->withToken($token)->post(self::URL.$race)->status());
            DB::statement('ALTER TABLE event_deliveries DROP CONSTRAINT fixture_failure');
            $this->assertSame(150, $bonus->fresh()->balance_minor);
            $this->assertDatabaseCount('events', 4);
            $this->assertDatabaseCount('ledger_entries', 4);
            $this->assertDatabaseCount('transactions', 4);
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn ($id) => $pool->acceptJson()->timeout(8)->withoutRedirecting()->withToken($token)->post(self::URL.$id),
                [$race, $race, $different, $different],
            ));
            $this->assertEqualsCanonicalizing([200, 200, 422, 422], array_map(fn ($r) => $r->status(), $responses));
            $success = array_values(array_filter($responses, fn ($r) => $r->successful()));
            $this->assertEqualsCanonicalizing([false, true], array_map(fn ($r) => $r->json('idempotent_replay'), $success));
            $this->assertSame($success[0]->json('transaction_id'), $success[1]->json('transaction_id'));
            $this->assertSame(60, $bonus->fresh()->balance_minor);
            $this->assertDatabaseCount('events', 5);
            $this->assertDatabaseCount('ledger_entries', 5);
            $this->assertDatabaseCount('transactions', 5);
        }
    }
}
