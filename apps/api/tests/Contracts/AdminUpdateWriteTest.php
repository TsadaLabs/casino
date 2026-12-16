<?php

namespace Tests\Contracts;

use App\Models\User;
use App\Services\UpdateAgent;
use Illuminate\Support\Facades\DB;

class AdminUpdateWriteTest extends AdminReferenceWriteCase
{
    private int $step = 0;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createRateLimits();
        $this->directory = sys_get_temp_dir().'/contract-update-'.bin2hex(random_bytes(8));
        mkdir($this->directory);
        touch($this->directory.'/requests.lock');
        config(['updates.directory' => $this->directory, 'updates.managed' => true,
            'updates.version' => 'v0.2.0', 'app.demo_mode_enabled' => false, 'app.debug' => false]);
        DB::statement('CREATE TABLE contract_update_agent (owner_id bigint, current_version text NOT NULL, managed boolean NOT NULL, demo boolean NOT NULL, state json)');
        DB::statement('CREATE TABLE contract_update_commands (id bigserial PRIMARY KEY, payload json NOT NULL)');
        DB::table('contract_update_agent')->insert(['current_version' => 'v0.2.0', 'managed' => true, 'demo' => false]);
        $this->app->instance(UpdateAgent::class, new class extends UpdateAgent
        {
            public function isOwner(int $id): bool
            {
                return DB::table('contract_update_agent')->value('owner_id') === $id;
            }

            public function send(array $command): ?array
            {
                if (array_diff(array_keys($command), ['actor', 'action', 'current', 'plan', 'id', 'at'])) {
                    throw new \RuntimeException('Unexpected command fields.');
                }
                DB::table('contract_update_commands')->insert(['payload' => json_encode($command, JSON_THROW_ON_ERROR)]);
                $state = DB::table('contract_update_agent')->value('state');

                return $state === null ? null : json_decode($state, true, flags: JSON_THROW_ON_ERROR);
            }
        });
    }

    protected function tearDown(): void
    {
        if (isset($this->directory) && is_file($this->directory.'/requests.lock')) {
            unlink($this->directory.'/requests.lock');
            rmdir($this->directory);
        }
        parent::tearDown();
    }

    private function callUpdate(?string $token, string $action, int $status, array $input = []): array
    {
        $read = $action === 'status';
        $body = $this->adminRequest($token, $read ? 'GET' : 'POST', 'settings/updates'.($read ? '' : '/'.$action), $input, $status);
        $commands = DB::table('contract_update_commands')->orderBy('id')->pluck('payload')
            ->map(fn ($json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR))->all();
        foreach ($commands as $command) {
            $this->assertArrayNotHasKey('password', $command);
        }
        $this->recordResults('updates-'.$this->step++, compact('body', 'commands'));

        return $body['data'] ?? [];
    }

    private function owner(): array
    {
        $pass = bin2hex(random_bytes(16));
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now(), 'password' => $pass]);
        DB::table('contract_update_agent')->update(['owner_id' => $admin->id]);

        return [$admin->createToken('fixture')->plainTextToken, $pass];
    }

    public function test_update_preview_scopes_release_fields_and_disables_demo(): void
    {
        [$owner] = $this->owner();
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $player = User::factory()->create(['role' => 'player'])->createToken('fixture')->plainTextToken;
        $this->callUpdate(null, 'status', 401);
        $this->callUpdate($player, 'status', 403);
        $this->assertSame('offline', $this->callUpdate($owner, 'status', 200)['phase']);
        $this->callUpdate($admin, 'check', 503);
        $state = ['phase' => 'ready', 'current' => 'v0.2.0', 'plan' => str_repeat('a', 48), 'history' => [['phase' => 'done']],
            'release' => ['version' => 'v0.10.0', 'minimum' => 'v0.1.0', 'verified' => true, 'compatible' => true,
                'id' => str_repeat('b', 64), 'notes' => 'fixture', 'internal' => 'excluded']];
        DB::table('contract_update_agent')->update(['state' => json_encode($state)]);
        $preview = $this->callUpdate($admin, 'status', 200);
        $this->assertTrue($preview['available']);
        $this->assertTrue($preview['compatible']);
        $this->assertNull($preview['plan']);
        $this->assertArrayNotHasKey('internal', $preview['release']);
        $this->assertSame($state['plan'], $this->callUpdate($owner, 'status', 200)['plan']);
        $this->callUpdate($admin, 'check', 202);
        foreach (['prepare', 'install', 'cancel'] as $action) {
            $this->callUpdate($admin, $action, 403);
        }
        $state['current'] = 'v0.1.0';
        $state['release']['minimum'] = 'v0.3.0';
        DB::table('contract_update_agent')->update(['state' => json_encode($state)]);
        $preview = $this->callUpdate($owner, 'status', 200);
        $this->assertNull($preview['plan']);
        $this->assertFalse($preview['compatible']);
        config(['app.demo_mode_enabled' => true]);
        DB::table('contract_update_agent')->update(['demo' => true]);
        $this->assertSame('disabled', $this->callUpdate($owner, 'status', 200)['phase']);
        $this->callUpdate($owner, 'check', 403);
    }

    public function test_owner_confirmation_and_separate_read_write_limits(): void
    {
        [$owner, $password] = $this->owner();
        DB::table('contract_update_agent')->update(['state' => json_encode(['phase' => 'ready'])]);
        $this->callUpdate($owner, 'prepare', 422, ['id' => 'invalid']);
        $this->callUpdate($owner, 'prepare', 202, ['id' => str_repeat('c', 64), 'actor' => 999]);
        $this->callUpdate($owner, 'install', 422, ['password' => bin2hex(random_bytes(12))]);
        $this->callUpdate($owner, 'install', 202, ['password' => $password, 'plan' => str_repeat('a', 48), 'at' => 2000000000, 'unrelated' => true]);
        $this->callUpdate($owner, 'cancel', 202, ['password' => $password]);
        $this->callUpdate($owner, 'check', 429);
        $this->callUpdate($owner, 'status', 200);
        $this->assertDatabaseCount('contract_update_commands', 4);
    }
}
