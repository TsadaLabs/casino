<?php

namespace Tests\Contracts;

use App\Jobs\SyncGamingDbxCatalogJob;
use App\Models\CatalogSyncRun;
use App\Models\Provider;
use App\Models\ProviderCredential;
use App\Models\User;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

class AdminGamingDbxWriteTest extends AdminProviderRequestCase
{
    private int $step = 0;

    private function bindFixture(ProviderCredential $credential): void
    {
        $credential->refresh();
        $value = trim((string) $credential->value);
        $this->assertTrue($value !== '' && ! hash_equals($value, $credential->getRawOriginal('value')));
        DB::table('contract_gamingdbx_bindings')->updateOrInsert(['credential_id' => $credential->id], [
            'cipher_hash' => hash('sha256', $credential->getRawOriginal('value')),
            'token_hash' => hash('sha256', $value),
        ]);
    }

    private function invoke(?string $token, int $status, ?string $mode = null): array
    {
        $test = $mode === null;
        $body = $this->adminRequest($token, 'POST', 'providers/gamingdbx/'.($test ? 'test' : 'sync-runs'),
            $test || $mode === '' ? [] : ['mode' => $mode], $status);
        $data = $body['data'] ?? [];
        if (isset($data['id'])) {
            $run = CatalogSyncRun::findOrFail($data['id']);
            foreach (['created_at', 'updated_at', 'heartbeat_at'] as $field) {
                $this->assertSame($run->$field->getTimestamp(), Carbon::parse($data[$field])->getTimestamp());
                $body['data'][$field] = '<checked>';
            }
        }
        $this->assertArrayNotHasKey('snapshot_cursor', $data);
        $this->assertArrayNotHasKey('committed_cursor', $data);
        $jobs = getenv('WRITE_TEST_TARGET') === 'go'
            ? DB::table('catalog_jobs')->orderBy('run_id')->pluck('run_id')->all()
            : Queue::pushed(SyncGamingDbxCatalogJob::class)->map(fn ($job) => (new \ReflectionProperty($job, 'runId'))->getValue($job))->values()->all();
        $this->recordResults('gamingdbx-'.$this->step++, ['body' => $body, 'jobs' => $jobs, 'calls' => $this->calls(),
            'runs' => CatalogSyncRun::orderBy('id')->get(['id', 'status', 'provider_id', 'mode', 'per_page'])->toArray()]);

        return $data;
    }

    public function test_manifest_rotation_full_and_incremental_sync_with_php_owned_credentials(): void
    {
        Queue::fake();
        config(['app.debug' => false]);
        DB::statement('CREATE TABLE contract_gamingdbx_bindings (credential_id bigint PRIMARY KEY REFERENCES provider_credentials(id), cipher_hash text NOT NULL, token_hash text NOT NULL)');
        DB::statement('CREATE TABLE contract_manifest_requests (digest text PRIMARY KEY, token_hash text NOT NULL, expires_at timestamptz NOT NULL)');
        DB::statement('CREATE TABLE catalog_jobs (run_id bigint PRIMARY KEY REFERENCES catalog_sync_runs(id))');
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $player = User::factory()->create(['role' => 'player'])->createToken('fixture')->plainTextToken;
        $provider = Provider::where('slug', 'gamingdbx')->firstOrFail();
        $provider->update(['type' => 'catalog', 'is_active' => false, 'config' => ['gamingdbx' => ['base_url' => 'http://simulator:8090']]]);
        foreach ([null, 'full'] as $mode) {
            $this->invoke(null, 401, $mode);
            $this->invoke($player, 403, $mode);
        }
        $this->invoke($admin, 422, '');
        $this->invoke($admin, 422, 'other');
        $this->invoke($admin, 422, 'full');
        $this->invoke($admin, 422);
        $credential = ProviderCredential::create(['provider_id' => $provider->id, 'name' => 'api_key', 'value' => bin2hex(random_bytes(32))]);
        $this->bindFixture($credential);
        $this->respond('/manifest', ['data' => ['schema_version' => 'v1', 'counts' => ['studios' => 3, 'games' => 6], 'snapshot_cursor' => 'fixture']]);
        $this->assertTrue($this->invoke($admin, 200)['has_snapshot_cursor']);
        $provider->update(['is_active' => true]);
        $credential->update(['value' => bin2hex(random_bytes(32))]);
        if (getenv('WRITE_TEST_TARGET') === 'go') {
            foreach (['test', 'sync-runs'] as $action) {
                $this->adminRequest($admin, 'POST', 'providers/gamingdbx/'.$action, ['mode' => 'full'], 422);
            }
            $this->assertDatabaseCount('catalog_jobs', 0);
        }
        $this->bindFixture($credential);
        $this->respond('/manifest', ['studios_count' => 5, 'games_count' => 12]);
        $this->assertSame(12, $this->invoke($admin, 200)['games_count']);
        $this->assertDatabaseCount('contract_manifest_requests', 0);
        $this->invoke($admin, 422, 'incremental');
        $full = $this->invoke($admin, 202, 'full');
        $this->assertSame($full['id'], $this->invoke($admin, 409, 'incremental')['id']);
        $run = CatalogSyncRun::findOrFail($full['id']);
        $run->update(['status' => 'completed']);
        $this->invoke($admin, 422, 'incremental');
        $run->update(['committed_cursor' => 'fixture']);
        $next = $this->invoke($admin, 202, 'incremental');
        $this->assertSame('incremental', $next['mode']);
        if (getenv('WRITE_TEST_TARGET') === 'go') {
            CatalogSyncRun::query()->update(['status' => 'completed']);
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn () => $pool->acceptJson()->timeout(8)->withoutRedirecting()->withToken($admin)
                    ->post('http://write-pilot:8091/api/admin/providers/gamingdbx/sync-runs', ['mode' => 'full']), range(1, 4)
            ));
            $this->assertEqualsCanonicalizing([202, 409, 409, 409], array_map(fn ($response) => $response->status(), $responses));
            $this->assertDatabaseCount('catalog_jobs', 3);
        }
    }
}
