<?php

namespace Tests\Contracts;

use App\Jobs\LinkSlotegratorCatalogJob;
use App\Jobs\SyncSlotegratorGamesJob;
use App\Jobs\SyncSlotegratorTagsJob;
use App\Models\CatalogSyncRun;
use App\Models\Provider;
use App\Models\SlotegratorSyncRun;
use App\Models\User;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

class AdminSyncWriteTest extends AdminReferenceWriteCase
{
    private int $step = 0;

    private const JOBS = [
        'games' => SyncSlotegratorGamesJob::class,
        'tags' => SyncSlotegratorTagsJob::class,
        'catalog-link' => LinkSlotegratorCatalogJob::class,
    ];

    private function requestRun(?string $token, string $route, int $status, array $input = []): array
    {
        $body = $this->adminRequest($token, 'POST', 'providers/'.$route, $input, $status);
        DB::purge('slotegrator');
        $model = str_starts_with($route, 'gamingdbx/') ? CatalogSyncRun::class : SlotegratorSyncRun::class;
        if (isset($body['data']['id'])) {
            $saved = $model::findOrFail($body['data']['id']);
            foreach (['created_at', 'updated_at', 'heartbeat_at', 'cancelled_at'] as $key) {
                if ($body['data'][$key] !== null) {
                    $this->assertSame($saved->$key->getTimestamp(), Carbon::parse($body['data'][$key])->getTimestamp());
                    $body['data'][$key] = '<checked>';
                } else {
                    $this->assertNull($saved->$key);
                }
            }
        }
        $runs = $model::orderBy('id')->get()->map(fn ($run) => [
            $run->except(['created_at', 'updated_at', 'heartbeat_at', 'cancelled_at']),
            $run->heartbeat_at !== null, $run->cancelled_at !== null,
        ])->all();
        $jobs = [];
        foreach (self::JOBS as $kind => $class) {
            if (getenv('WRITE_TEST_TARGET') === 'go') {
                $jobs[$kind] = DB::connection('slotegrator')->table('slot_sync_jobs')
                    ->where('resource', $kind)->orderBy('run_id')->pluck('run_id')->all();
            } else {
                $jobs[$kind] = Queue::pushed($class)->map(fn ($job) => (new \ReflectionProperty($job, 'runId'))->getValue($job))->values()->all();
            }
        }
        $this->recordResults('sync-'.$this->step++, compact('body', 'runs', 'jobs'));

        return $body['data'] ?? [];
    }

    public function test_sync_runs_queue_once_and_cancellation_preserves_scope_and_finished_runs(): void
    {
        Queue::fake();
        DB::connection('slotegrator')->statement('CREATE TABLE slot_sync_jobs (run_id bigint PRIMARY KEY REFERENCES slotegrator_sync_runs(id), resource text NOT NULL)');
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $player = User::factory()->create(['role' => 'player'])->createToken('fixture')->plainTextToken;
        $this->requestRun(null, 'slotegrator/sync-runs', 401);
        $this->requestRun($player, 'slotegrator/tags/sync-runs', 403);
        foreach (['sync-runs' => 'games', 'tags/sync-runs' => 'tags', 'catalog-link-runs' => 'catalog-link'] as $path => $kind) {
            $base = 'slotegrator/'.$path;
            $this->requestRun($admin, $base, 422, ['mode' => 'wrong']);
            $created = $this->requestRun($admin, $base, 202, $kind === 'tags' ? ['mode' => 'incremental'] : []);
            $this->assertSame($kind, $created['resource']);
            $this->assertSame('queued', $created['status']);
            $this->requestRun($admin, $base, 409);
            $id = $created['id'];
            $cancel = $base.'/'.$id.'/cancel';
            $this->requestRun($player, $cancel, 403);
            $this->requestRun($admin, $base.'/999999/cancel', 404);
            $this->requestRun($admin, ($kind === 'games' ? 'slotegrator/tags/sync-runs/' : 'slotegrator/sync-runs/').$id.'/cancel', 404);
            if ($kind === 'tags') {
                SlotegratorSyncRun::findOrFail($id)->update(['status' => 'running']);
            }
            $this->assertSame('cancelling', $this->requestRun($admin, $cancel, 200)['status']);
            $original = SlotegratorSyncRun::findOrFail($id)->cancelled_at;
            $this->requestRun($admin, $cancel, 200);
            $this->assertTrue($original->equalTo(SlotegratorSyncRun::findOrFail($id)->cancelled_at));
            $this->requestRun($admin, $base, 409);
            SlotegratorSyncRun::findOrFail($id)->update(['status' => 'completed']);
            $this->assertSame('completed', $this->requestRun($admin, $cancel, 200)['status']);
        }
        $provider = Provider::where('slug', 'gamingdbx')->sole();
        $other = Provider::factory()->create(['slug' => 'other', 'type' => Provider::TYPE_CATALOG]);
        $wrong = CatalogSyncRun::create(['provider_id' => $other->id, 'status' => 'running']);
        $right = CatalogSyncRun::create(['provider_id' => $provider->id, 'status' => 'queued']);
        $base = 'gamingdbx/sync-runs/';
        $this->requestRun($admin, $base.$wrong->id.'/cancel', 404);
        $this->requestRun($admin, $base.'999999/cancel', 404);
        $this->assertSame('cancelling', $this->requestRun($admin, $base.$right->id.'/cancel', 200)['status']);
        $this->assertSame('running', $wrong->fresh()->status);

        if (getenv('WRITE_TEST_TARGET') === 'go') {
            $this->checkConcurrentStarts($admin);
        }
    }

    private function checkConcurrentStarts(string $token): void
    {
        $url = 'http://write-pilot:8091/api/admin/providers/slotegrator/sync-runs';
        $db = DB::connection('slotegrator');
        $db->statement('ALTER TABLE slot_sync_jobs ADD CONSTRAINT test_failure CHECK (false) NOT VALID');
        $this->assertSame(500, Http::acceptJson()->withoutRedirecting()->withToken($token)->post($url, ['mode' => 'full'])->status());
        $this->assertSame(3, SlotegratorSyncRun::count());
        $db->statement('ALTER TABLE slot_sync_jobs DROP CONSTRAINT test_failure');
        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn () => $pool->acceptJson()->timeout(8)->withoutRedirecting()->withToken($token)->post($url, ['mode' => 'full']),
            range(1, 4)
        ));
        $statuses = array_map(fn ($response) => $response->status(), $responses);
        sort($statuses);
        $this->assertSame([202, 409, 409, 409], $statuses);
        $this->assertSame(4, SlotegratorSyncRun::count());
        $this->assertSame(4, $db->table('slot_sync_jobs')->count());
    }
}
