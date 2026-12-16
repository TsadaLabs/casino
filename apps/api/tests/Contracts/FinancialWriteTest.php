<?php

namespace Tests\Contracts;

use App\Jobs\ProcessWithdrawalRequestJob;
use App\Models\Bonus;
use App\Models\Currency;
use App\Models\Event;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use App\Models\User;
use App\Models\Wallet;
use App\Settings\WithdrawalSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

class FinancialWriteTest extends WriteContractCase
{
    use \Tests\Traits\CpayWebhookFixture;

    private bool $go;

    private User $player;

    private Currency $currency;

    private Wallet $wallet;

    private string $adminToken;

    private string $token;

    private int $step = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->go = getenv('WRITE_TEST_TARGET') === 'go';
        $this->fakeDeliveries();
        Queue::fake([ProcessWithdrawalRequestJob::class, \App\Jobs\ProcessRecordedEventJob::class]);
        DB::statement('CREATE TABLE withdrawal_jobs(request_id bigint primary key)');
        $this->currency = Currency::factory()->create(['code' => 'USD', 'name' => 'USD', 'symbol' => 'USD', 'precision' => 2, 'is_enabled' => true, 'is_default' => true]);
        $this->adminToken = User::factory()->create(['role' => 'admin'])->createToken('fixture')->plainTextToken;
        $this->player = User::factory()->create(['role' => 'player', 'email' => 'cash@example.test']);
        $this->token = $this->player->createToken('fixture')->plainTextToken;
        $this->wallet = Wallet::create(['user_id' => $this->player->id, 'currency_id' => $this->currency->id, 'type' => 'funds']);
    }

    private function command(string $path, array $data, int $expected, ?string $token = null): array
    {
        $this->app['auth']->forgetGuards();
        $token ??= str_starts_with($path, 'admin/') ? $this->adminToken : $this->token;
        $response = $this->go ? Http::acceptJson()->withoutRedirecting()->timeout(9)->withToken($token)->post('http://write-pilot:8091/api/'.$path, $data) : $this->withToken($token)->postJson('/api/'.$path, $data);
        $this->assertSame($expected, $response->status(), $path.' '.$this->step);
        DB::purge('pgsql');
        $body = $response->json();
        if (isset($body['data'])) {
            foreach ($body['data'] as $key => $value) {
                if (str_ends_with($key, '_at') && $value !== null) {
                    $this->assertTrue(strtotime($value) !== false);
                    $body['data'][$key] = '<timestamp>';
                }
            }
        }
        $intents = $this->committedIntents(($body['code'] ?? null) === 'INSUFFICIENT_FUNDS');
        $this->recordResults('financial-'.$this->step++, compact('body') + [
            'wallets' => DB::table('wallets')->orderBy('id')->get(['id', 'user_id', 'type', 'currency_id', 'balance_minor']),
            'entries' => DB::table('ledger_entries')->orderBy('id')->get(['wallet_id', 'transaction_id', 'user_bonus_id', 'entry_type', 'amount_minor', 'direction', 'balance_before_minor', 'balance_after_minor']),
            'transactions' => DB::table('transactions')->orderBy('id')->get(['user_id', 'wallet_id', 'amount', 'type', 'transaction_scope', 'status', 'idempotency_key']),
            'events' => Event::orderBy('id')->get(['user_id', 'event_type', 'event_details', 'provider_name', 'source'])->toArray(),
            'intents' => $intents,
            'bonuses' => DB::table('user_bonuses')->orderBy('id')->get(['id', 'status', 'user_id', 'bonus_balance_minor', 'bonus_amount_minor', 'cancel_reason']),
            'payments' => DB::table('payments')->orderBy('id')->get(['user_id', 'wallet_id', 'amount_minor', 'type', 'status', 'provider_currency_route_id']),
            'jobs' => $this->go ? DB::table('withdrawal_jobs')->count() : Queue::pushed(ProcessWithdrawalRequestJob::class)->count(),
        ]);

        return $body['data'] ?? [];
    }

    public function test_bonus_issue_queue_and_player_cancel(): void
    {
        $path = 'admin/players/'.$this->player->id.'/bonuses';
        $ids = [];
        foreach ([1, 2, 3] as $i) {
            $b = Bonus::create(['code' => 'FIXTURE'.$i, 'name' => 'Fixture', 'type' => 'no_deposit', 'status' => 'active', 'currency_id' => $this->currency->id, 'amount_minor' => 1500, 'wagering_multiplier' => '2.50', 'validity_hours' => 72,
                'wallet_mode' => 'bonus_first', 'bonus_mode' => 'sticky', 'win_mode' => 'lock_to_bonus', 'completion_mode' => 'release_locked_winnings_and_forfeit_bonus_remainder', 'is_claimable' => $i === 3]);
            $data = $this->command($path, ['bonus_id' => $b->id], 201);
            $this->assertSame(['active', 'pending', 'offered'][$i - 1], $data['status']);
            $ids[] = $data['id'];
        }
        $other = User::factory()->create(['role' => 'player'])->createToken('fixture')->plainTextToken;
        $this->command("player/bonuses/$ids[0]/cancel", [], 404, $other);
        foreach ([$ids[2], $ids[0], $ids[1]] as $id) {
            $this->command("player/bonuses/$id/cancel", [], 200);
        }
        $this->command("player/bonuses/$ids[0]/cancel", [], 422);
        $this->assertSame(0, (int) Wallet::sum('balance_minor'));
        $this->assertDatabaseCount('ledger_entries', 4);
    }

    private function route(string $slug, array $config = []): ProviderCurrencyRoute
    {
        $provider = Provider::factory()->create(['name' => $slug, 'slug' => $slug, 'type' => 'payment', 'is_active' => true, 'config' => $config]);

        return ProviderCurrencyRoute::create(['provider_id' => $provider->id, 'currency_id' => $this->currency->id, 'provider_currency_code' => 'USD', 'network_code' => 'TEST', 'network_label' => 'Test', 'direction' => 'both', 'cpay_currency_id' => 'fixture', 'is_active' => true]);
    }

    public function test_deposit_replay_and_withdrawal_decisions(): void
    {
        $settings = app(WithdrawalSettings::class);
        $settings->manual_approval_threshold_minor = 100;
        $settings->manual_approval_enabled = true;
        $settings->save();
        $route = $this->route('dummy');
        $meta = ['provider' => 'dummy', 'provider_currency_route_id' => $route->id];
        $deposit = ['amount' => '12.30', 'currency_id' => $this->currency->id, 'idempotency_key' => 'fixture-deposit', 'meta' => $meta];
        $this->command('player/deposit-requests', ['amount' => '0.009'] + $deposit, 422);
        $this->command('player/deposit-requests', $deposit, 201);
        $this->command('player/deposit-requests', $deposit, 200);
        $this->assertSame(1230, $this->wallet->fresh()->balance_minor);
        $withdraw = ['amount' => '1.00', 'wallet_id' => $this->wallet->id, 'idempotency_key' => 'fixture-withdraw', 'meta' => $meta + ['to' => 'fixture', 'comment' => 'test']];

        $id = $this->command('player/withdrawal-requests', $withdraw, 201)['withdrawal_request_id'];
        $this->command('player/withdrawal-requests', $withdraw, 200);
        if ($this->go) {
            $client = Http::acceptJson()->withToken($this->token);
            $changed = $withdraw;
            $changed['meta']['to'] = 'different';
            $this->assertSame(409, $client->post('http://write-pilot:8091/api/player/withdrawal-requests', $changed)->status());
            foreach (['wr:reject:1', 'cpay:deposit:reserved'] as $reserved) {
                $this->assertSame(422, $client->post('http://write-pilot:8091/api/player/deposit-requests', ['idempotency_key' => $reserved] + $deposit)->status());
            }
            $this->assertDatabaseCount('ledger_entries', 2);
        }
        $this->command("admin/withdrawal-requests/$id/approve", [], 403, $this->token);
        $this->command("admin/withdrawal-requests/$id/approve", [], 200);
        $this->command("admin/withdrawal-requests/$id/approve", [], 422);
        $second = $this->command('player/withdrawal-requests', ['idempotency_key' => 'fixture-second'] + $withdraw, 201)['withdrawal_request_id'];
        $this->command("admin/withdrawal-requests/$second/reject", ['reason' => ' test '], 200);
        $this->command("admin/withdrawal-requests/$second/reject", ['reason' => 'test'], 422);
        $this->assertSame(1130, $this->wallet->fresh()->balance_minor);
        $auto = $this->command('player/withdrawal-requests', ['idempotency_key' => 'fixture-auto', 'amount' => '0.32'] + $withdraw, 201);
        $this->assertSame('approved_auto', $auto['withdrawal_status']);
        $this->assertSame(1098, $this->wallet->fresh()->balance_minor);
        $this->command('player/withdrawal-requests', ['amount' => '50', 'idempotency_key' => 'fixture-insufficient'] + $withdraw, 422);
        $this->assertDatabaseCount('ledger_entries', 5);
    }

    public function test_deposit_address_is_scoped_and_reused(): void
    {
        DB::statement('CREATE TABLE contract_responses(path text primary key,status integer, body json, calls int default 0)');
        foreach (['/api/public/currency?page=1&limit=200' => ['data' => ['pages' => 1, 'currencies' => [['_id' => 'fixture', 'name' => 'USD', 'nodeType' => 'TEST']]]], '/api/public/wallet/fixture' => ['data' => ['address' => 'fixture-address', 'id' => 'fixture-wallet']]] as $path => $payload) {
            DB::table('contract_responses')->insert(['path' => $path, 'status' => 200, 'body' => json_encode($payload)]);
        }
        $route = $this->route('cpay', ['cpay' => ['base_url' => 'http://simulator:8090', 'public_key' => 'fixture', 'private_key' => bin2hex(random_bytes(32))]]);
        $path = 'player/wallets/'.$this->wallet->id.'/deposit-address';
        $input = ['provider_currency_route_id' => $route->id];
        $this->command($path, $input, 403, User::factory()->create(['role' => 'player'])->createToken('fixture')->plainTextToken);
        $first = $this->command($path, $input, 200);
        $this->assertSame('fixture-address', $first['address']);
        $this->assertSame($first, $this->command($path, $input, 200));
        $this->assertDatabaseCount('wallet_addresses', 1);
        $this->assertSame(2, (int) DB::table('contract_responses')->sum('calls'));
    }

    private function deliverCpay(array $payload, string $key, int $status = 200, int $ttl = 300, bool $tamper = false, bool $compare = true): void
    {
        $id = $payload['wallet']['id'];
        $salt = bin2hex(random_bytes(16));
        $data = $this->encryptCryptoJsAes(json_encode($payload, JSON_THROW_ON_ERROR), $salt);
        [$head,$body] = explode('.', $this->makeJwt(['id' => $id, 'salt' => $this->encryptCryptoJsAes($salt, $id), 'exp' => time() + $ttl, 'body_sha256' => hash('sha256', $data)]));
        $jwt = $head.'.'.$body.'.'.$this->base64UrlEncode(hash_hmac('sha256', $head.'.'.$body, $key, true));
        if ($tamper) {
            $data = $this->encryptCryptoJsAes(json_encode(['amount' => '99.99'] + $payload, JSON_THROW_ON_ERROR), $salt);
        }
        $res = $this->go ? Http::acceptJson()->withToken($jwt)->post('http://write-pilot:8091/api/hooks/cpay', compact('data')) : $this->withToken($jwt)->postJson('/api/hooks/cpay', compact('data'));
        DB::purge('pgsql');
        $this->assertSame($status, $res->status(), 'callback '.$this->step);
        $this->assertSame($status === 200 ? 'ok' : 'error', $res->json('status'));
        if ($compare && ($status === 200 || $ttl < 0)) {
            $this->recordResults('cpay-'.$this->step++, [
                'body' => $res->json(),
                'receipts' => DB::table('webhook_inbox_events')->orderBy('id')->get(['deduplication_key', 'receipt_count', 'processing_attempts', 'status', 'provider_transaction_id']),
                'payments' => DB::table('payments')->orderBy('id')->get(['type', 'amount_minor', 'status', 'provider_payment_id', 'provider_transaction_id', 'idempotency_key']),
                'withdrawals' => DB::table('withdrawal_requests')->orderBy('id')->get(['status', 'amount_minor']),
                'balance' => $this->wallet->fresh()->balance_minor,
                'entries' => DB::table('ledger_entries')->orderBy('id')->get(['amount_minor', 'direction', 'reference_type', 'reference_id', 'balance_after_minor']),
                'events' => Event::orderBy('id')->get(['event_type', 'source', 'event_details', 'provider_name', 'error_code'])->toArray(),
                'intents' => $this->deliveryIntents(),
            ]);
        }
    }

    public function test_cpay_receipt_settlement_and_replay(): void
    {
        $key = bin2hex(random_bytes(32));
        $route = $this->route('cpay', ['cpay' => ['base_url' => 'http://simulator:8090', 'public_key' => 'fixture', 'private_key' => $key]]);
        \App\Models\WalletAddress::create(['provider_id' => $route->provider_id, 'wallet_id' => $this->wallet->id, 'provider_currency_route_id' => $route->id, 'address' => 'fixture-address', 'reference' => 'fixture-wallet', 'type' => 'deposit', 'status' => 'active', 'is_default' => true]);
        $p = ['wallet' => ['id' => 'fixture-wallet'], 'orderId' => 'fixture-order', 'incomingTxHash' => 'fixture-in', 'hash' => 'fixture-hash', 'currency' => 'USD', 'amount' => '12.30', 'systemStatus' => 'Done', 'status' => true, 'typeTransaction' => 'Replenishment'];
        $this->deliverCpay($p, $key, 401, -30);
        if ($this->go) {
            $this->deliverCpay($p, bin2hex(random_bytes(32)), 401);
        }
        if ($this->go) {
            $this->deliverCpay($p, $key, 401, tamper: true);
        }
        $this->assertDatabaseCount('webhook_inbox_events', 0);
        $this->deliverCpay(['orderId' => 'other', 'wallet' => ['id' => 'other']] + $p, $key);
        $this->assertDatabaseHas('webhook_inbox_events', ['status' => 'unmatched']);
        $this->deliverCpay(['typeTransaction' => 'InitialReplenishmentDetect', 'systemStatus' => 'Pending'] + $p, $key);
        $this->assertSame(0, $this->wallet->fresh()->balance_minor);
        $this->deliverCpay($p, $key);
        $this->deliverCpay($p, $key);
        $this->assertDatabaseHas('webhook_inbox_events', ['status' => 'processed', 'receipt_count' => 2, 'processing_attempts' => 1]);
        $this->assertSame(1230, $this->wallet->fresh()->balance_minor);
        $this->assertDatabaseCount('ledger_entries', 1);
        $settings = app(WithdrawalSettings::class);
        $settings->manual_approval_enabled = false;
        $settings->save();
        foreach (['Failed', 'Done'] as $i => $system) {
            $order = 'fixture-out-'.$i;
            $out = $this->command('player/withdrawal-requests', ['wallet_id' => $this->wallet->id, 'amount' => '1.00', 'idempotency_key' => $order, 'meta' => ['provider' => 'cpay', 'provider_currency_route_id' => $route->id, 'to' => 'fixture-destination']], 201);
            $qid = $out['withdrawal_request_id'];
            $pid = DB::table('withdrawal_requests')->where('id', $qid)->value('payment_id');
            // Fixture handoff from the outbound worker. No provider call.
            DB::table('withdrawal_requests')->where('id', $qid)->update(['status' => 'processing']);
            DB::table('payments')->where('id', $pid)->update(['status' => 'processing', 'provider_payment_id' => $order]);
            $notice = ['typeTransaction' => 'Withdrawal', 'orderId' => $order, 'hash' => $order.'-hash', 'systemStatus' => $system, 'amount' => '1.00', 'status' => $system === 'Done'] + $p;
            unset($notice['incomingTxHash']);
            $this->deliverCpay($notice, $key);
            $this->deliverCpay($notice, $key);
            $this->assertDatabaseHas('withdrawal_requests', ['id' => $qid, 'status' => $i ? 'confirmed' : 'failed']);
            $this->assertSame(1230 - 100 * $i, $this->wallet->fresh()->balance_minor);
        }
        if ($this->go) {
            // A late failure after confirmation cannot trigger a second credit.
            $this->deliverCpay(['status' => false, 'systemStatus' => 'Failed'] + $notice, $key, compare: false);
            $this->assertDatabaseHas('webhook_inbox_events', ['external_event_id' => $order, 'status' => 'failed']);
            $this->assertDatabaseHas('withdrawal_requests', ['id' => $qid, 'status' => 'confirmed']);
            $this->assertSame(1130, $this->wallet->fresh()->balance_minor);
            $this->assertDatabaseCount('ledger_entries', 4);
        }
    }
}
