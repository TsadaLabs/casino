<?php

namespace Tests\Feature;

use App\Http\Middleware\UpdateMaintenance;
use App\Models\User;
use App\Services\UpdateAgent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class AdminUpdateTest extends TestCase
{
    use RefreshAllDatabases;

    private const URL = '/api/admin/settings/updates';

    protected function setUp(): void
    {
        parent::setUp();
        config(['updates.version' => 'v0.2.0', 'updates.managed' => true, 'app.demo_mode_enabled' => false]);
        $this->withoutMiddleware(UpdateMaintenance::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create(['role' => 'admin', 'password' => 'synthetic-password']);
        $this->actingAs($user, 'sanctum');

        return $user;
    }

    public function test_authentication_and_verified_admin_required(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'player']), 'sanctum')
            ->getJson(self::URL)->assertForbidden();
        $this->actingAs(User::factory()->unverified()->create(['role' => 'admin']), 'sanctum')
            ->getJson(self::URL)->assertForbidden();
    }

    public function test_admin_sees_newer_release_but_cannot_manage_or_see_plan(): void
    {
        $this->admin();
        $agent = $this->mock(UpdateAgent::class);
        $agent->shouldReceive('isOwner')->andReturn(false);
        $agent->shouldReceive('send')->once()->andReturn([
            'phase' => 'ready', 'current' => 'v0.2.0', 'plan' => 'private',
            'release' => ['version' => 'v0.10.0', 'verified' => true, 'compatible' => true, 'minimum' => 'v0.1.0'],
        ]);
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.available', true)
            ->assertJsonPath('data.compatible', true)->assertJsonPath('data.plan', null);
        foreach (['prepare', 'install', 'cancel'] as $action) {
            $this->postJson(self::URL.'/'.$action)->assertForbidden();
        }
    }

    public function test_demo_blocks_updates_even_for_owner(): void
    {
        $this->admin();
        config(['app.demo_mode_enabled' => true]);
        $this->mock(UpdateAgent::class)->shouldNotReceive('send');
        $this->postJson(self::URL.'/check')->assertForbidden();
        $this->postJson(self::URL.'/install')->assertForbidden();
        $this->getJson(self::URL)->assertJsonPath('data.phase', 'disabled');
    }

    public function test_install_requires_password_and_only_forwards_plan_and_actor(): void
    {
        $user = $this->admin();
        $agent = $this->mock(UpdateAgent::class);
        $agent->shouldReceive('isOwner')->with($user->id)->andReturn(true);
        $plan = str_repeat('a', 48);
        $agent->shouldReceive('send')->once()->with([
            'action' => 'install', 'actor' => $user->id, 'current' => 'v0.2.0', 'plan' => $plan,
        ])->andReturn(['phase' => 'downloading']);
        $this->postJson(self::URL.'/install', ['password' => 'wrong', 'plan' => $plan])->assertUnprocessable();
        $this->postJson(self::URL.'/install', ['password' => 'synthetic-password', 'plan' => 'bad'])->assertUnprocessable();
        $this->postJson(self::URL.'/install', [
            'password' => 'synthetic-password', 'plan' => $plan, 'actor' => 999, 'image' => 'ignored',
        ])->assertAccepted()->assertJsonPath('data.phase', 'downloading');
    }

    public function test_probe_detects_work_in_flight(): void
    {
        $this->artisan('updates:probe --schema')->expectsOutputToContain('"pending":0')->assertSuccessful();
        $this->artisan('updates:probe')->expectsOutputToContain('"busy":false')->assertSuccessful();
        DB::table('jobs')->insert([
            'queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => time(), 'created_at' => time(),
        ]);
        $this->artisan('updates:probe')->expectsOutputToContain('"busy":true')->assertSuccessful();
    }

    public function test_draining_allows_only_settlements_and_closed_gate_fails_closed(): void
    {
        $directory = sys_get_temp_dir().'/updates-'.bin2hex(random_bytes(5));
        mkdir($directory);
        config(['updates.directory' => $directory]);
        $middleware = new UpdateMaintenance;
        $send = fn ($path, $action = '') => $middleware->handle(
            Request::create('/api/'.$path, 'POST', ['action' => $action]), fn () => response('next')
        )->getStatusCode();

        try {
            $this->assertSame(503, $send('hooks/cpay'));
            touch($directory.'/requests.lock');
            $this->assertSame(200, $send('player/login'));
            touch($directory.'/draining');
            $this->assertSame(503, $send('player/login'));
            $this->assertSame(503, $send('hooks/slotegrator', 'bet'));
            $this->assertSame(200, $send('hooks/slotegrator', 'refund'));
            $this->assertSame(200, $send('hooks/cpay'));
            touch($directory.'/closed');
            $this->assertSame(503, $send('hooks/cpay'));
        } finally {
            foreach (glob($directory.'/*') as $file) {
                unlink($file);
            }
            rmdir($directory);
        }
    }
}
