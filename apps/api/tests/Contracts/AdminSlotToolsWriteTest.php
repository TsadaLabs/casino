<?php

namespace Tests\Contracts;

use App\Jobs\RunSlotegratorValidationJob;
use App\Models\Currency;
use App\Models\Game;
use App\Models\Provider;
use App\Models\Session;
use App\Models\SlotegratorSyncRun;
use App\Models\User;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

class AdminSlotToolsWriteTest extends AdminProviderRequestCase
{
    private const PREFIX = 'providers/slotegrator/';

    private int $step = 0;

    private function configureSlot(): Provider
    {
        return Provider::factory()->create(['type' => Provider::TYPE_GAME, 'slug' => 'slotegrator', 'is_active' => true,
            'config' => ['slotegrator' => ['base_url' => 'http://simulator:8090', 'merchant_id' => 'fixture', 'merchant_key' => bin2hex(random_bytes(32))]]]);
    }

    private function slotList(?string $token, string $resource, int $status): array
    {
        $body = $this->adminRequest($token, 'GET', self::PREFIX.$resource, [], $status);
        $this->recordResults('slot-list-'.$this->step++, ['body' => $body, 'calls' => $this->calls()]);

        return $body['data'] ?? [];
    }

    public function test_admin_lists_and_signed_limit_requests_use_the_local_simulator(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $player = User::factory()->create(['role' => 'player'])->createToken('fixture')->plainTextToken;
        foreach (['free-vouchers', 'jackpots', 'limits', 'free-spins'] as $name) {
            $this->slotList(null, $name, 401);
            $this->slotList($player, $name, 403);
            $this->assertSame([], $this->slotList($admin, $name, in_array($name, ['limits', 'free-spins'], true) ? 422 : 200));
        }
        $this->configureSlot();
        foreach (['limits' => '/limits', 'free-spins' => '/limits/freespin'] as $name => $path) {
            $this->respond($path, [
                ['amount' => '0.000000000001', 'currency' => 'USD', 'quantity' => '27', 'providers' => ['A', 1, '0', '', 'B', null]],
                ['amount' => 12, 'quantity' => 3, 'providers' => 'unknown'], null, [],
            ]);
            $data = $this->slotList($admin, $name, 200);
            $this->assertCount(3, $data);
            $this->assertSame(['A', 'B'], $data[0]['providers']);
            $this->assertSame(1, $this->calls()[$path]);
            $this->respond($path, [], 503);
            $this->slotList($admin, $name, 502);
            $this->assertSame(4, $this->calls()[$path]);
        }
        $this->assertDatabaseCount('ledger_entries', 0);
    }

    private function validation(?string $token, string $method, int $status): array
    {
        $body = $this->adminRequest($token, $method, self::PREFIX.'validation', [], $status);
        DB::purge('slotegrator');
        $data = $body['data'] ?? [];
        $run = $method === 'GET' ? ($data['run'] ?? null) : ($body['data'] ?? null);
        if ($run !== null) {
            $saved = SlotegratorSyncRun::findOrFail($run['id']);
            foreach (['created_at', 'updated_at'] as $field) {
                $this->assertSame($saved->$field->getTimestamp(), Carbon::parse($run[$field])->getTimestamp());
                $run[$field] = '<checked>';
            }
            $this->assertEquals($saved->meta, $run['meta']);
            $this->normalizeSession($run['meta']['session']);
            if ($method === 'GET') {
                $body['data']['run'] = $run;
            } else {
                $body['data'] = $run;
            }
        }
        if (isset($body['data']['session'])) {
            $this->normalizeSession($body['data']['session']);
        }
        $jobs = getenv('WRITE_TEST_TARGET') === 'go'
            ? DB::connection('slotegrator')->table('slot_sync_jobs')->where('resource', 'validation')->orderBy('run_id')->pluck('run_id')->all()
            : Queue::pushed(RunSlotegratorValidationJob::class)->map(fn ($job) => (new \ReflectionProperty($job, 'runId'))->getValue($job))->values()->all();
        $this->recordResults('validation-'.$this->step++, ['body' => $body, 'jobs' => $jobs, 'count' => SlotegratorSyncRun::count()]);

        return $data;
    }

    private function normalizeSession(array &$session): void
    {
        $this->assertSame(Session::findOrFail($session['id'])->created_at->toISOString(), $session['created_at']);
        $session['created_at'] = '<checked>';
    }

    public function test_validation_requires_recent_success_and_reuses_the_active_job(): void
    {
        Queue::fake();
        DB::connection('slotegrator')->statement('CREATE TABLE slot_sync_jobs (run_id bigint PRIMARY KEY REFERENCES slotegrator_sync_runs(id), resource text NOT NULL)');
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $player = User::factory()->create(['role' => 'player', 'email' => 'player@example.test']);
        $token = $player->createToken('fixture')->plainTextToken;
        foreach (['GET', 'POST'] as $method) {
            $this->validation(null, $method, 401);
            $this->validation($token, $method, 403);
            $this->validation($admin, $method, 422);
        }
        $provider = $this->configureSlot();
        $game = Game::factory()->create(['name' => 'Fixture', 'slug' => 'fixture', 'provider_id' => $provider->id]);
        $currency = Currency::factory()->create(['code' => 'USD', 'name' => 'Dollar']);
        $make = fn ($type, $status) => Session::create(['user_id' => $player->id, 'game_id' => $game->id, 'currency_id' => $currency->id,
            'session_type' => $type, 'status' => $status, 'redirect_url' => 'https://fixture.example.test/']);
        $this->travelTo(now()->subMinutes(16), fn () => $make('real', 'success'));
        $make('demo', 'success');
        $make('real', 'failed');
        $this->assertFalse($this->validation($admin, 'GET', 200)['eligible']);
        $this->validation($admin, 'POST', 422);
        $session = $make('real', 'success');
        $this->assertSame($session->id, $this->validation($admin, 'GET', 200)['session']['id']);
        $first = $this->validation($admin, 'POST', 202);
        $this->assertSame('validation', $first['resource']);
        $second = $make('real', 'success');
        $this->assertSame($first['id'], $this->validation($admin, 'POST', 202)['id']);
        $this->assertSame($second->id, $this->validation($admin, 'GET', 200)['session']['id']);
        SlotegratorSyncRun::findOrFail($first['id'])->update(['status' => 'completed']);
        $this->assertSame($second->id, $this->validation($admin, 'POST', 202)['meta']['session']['id']);
        $this->assertSame(2, SlotegratorSyncRun::count());
        if (getenv('WRITE_TEST_TARGET') === 'go') {
            SlotegratorSyncRun::query()->update(['status' => 'completed']);
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn () => $pool->acceptJson()->timeout(8)->withoutRedirecting()->withToken($admin)
                    ->post('http://write-pilot:8091/api/admin/'.self::PREFIX.'validation'), range(1, 4)
            ));
            foreach ($responses as $response) {
                $this->assertSame(202, $response->status());
                $this->assertSame(3, $response->json('data.id'));
            }
            $this->assertSame(3, DB::connection('slotegrator')->table('slot_sync_jobs')->count());
        }
    }
}
