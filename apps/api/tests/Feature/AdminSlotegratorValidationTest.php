<?php

namespace Tests\Feature;

use App\Jobs\RunSlotegratorValidationJob;
use App\Models\Currency;
use App\Models\Game;
use App\Models\Provider;
use App\Models\Session;
use App\Models\SlotegratorSyncRun;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class AdminSlotegratorValidationTest extends TestCase
{
    use RefreshAllDatabases;

    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);

        return $admin;
    }

    private function createSlotegratorProvider(): Provider
    {
        return Provider::query()->create([
            'name' => 'Slotegrator',
            'slug' => 'slotegrator',
            'type' => Provider::TYPE_GAME,
            'is_active' => true,
            'config' => [
                'slotegrator' => [
                    'base_url' => 'https://slotegrator.example.test/api/index.php/v1',
                    'merchant_id' => 'merchant-id',
                    'merchant_key' => 'merchant-key',
                    'timeout' => 10,
                    'verify_ssl' => false,
                ],
            ],
        ]);
    }

    private function createEligibleRealSession(): Session
    {
        $player = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'USD']);
        $game = Game::factory()->create();

        return Session::query()->create([
            'user_id' => $player->id,
            'game_id' => $game->id,
            'currency_id' => $currency->id,
            'session_type' => 'real',
            'redirect_url' => 'https://launch.example.test/real-session',
            'status' => Session::STATUS_SUCCESS,
            'created_at' => now()->subMinutes(5),
            'updated_at' => now()->subMinutes(5),
        ]);
    }

    public function test_guest_cannot_access_slotegrator_validation_endpoints(): void
    {
        $this->getJson('/api/admin/providers/slotegrator/validation')->assertUnauthorized();
        $this->postJson('/api/admin/providers/slotegrator/validation')->assertUnauthorized();
    }

    public function test_non_admin_cannot_access_slotegrator_validation_endpoints(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'player']));

        $this->getJson('/api/admin/providers/slotegrator/validation')->assertForbidden();
        $this->postJson('/api/admin/providers/slotegrator/validation')->assertForbidden();
    }

    public function test_validation_info_returns_eligible_recent_real_session(): void
    {
        $this->actingAsAdmin();
        $this->createSlotegratorProvider();
        $session = $this->createEligibleRealSession();

        $this->getJson('/api/admin/providers/slotegrator/validation')
            ->assertOk()
            ->assertJsonPath('data.eligible', true)
            ->assertJsonPath('data.session.id', $session->id)
            ->assertJsonPath('data.session.session_type', 'real')
            ->assertJsonPath('data.session.status', Session::STATUS_SUCCESS)
            ->assertJsonPath('data.run', null);
    }

    public function test_validation_start_requires_recent_real_session(): void
    {
        $this->actingAsAdmin();
        $this->createSlotegratorProvider();

        $this->postJson('/api/admin/providers/slotegrator/validation')
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'slotegrator.validation.session_required');
    }

    public function test_admin_can_start_slotegrator_self_validation_run(): void
    {
        Queue::fake();

        $this->actingAsAdmin();
        $this->createSlotegratorProvider();
        $session = $this->createEligibleRealSession();

        $response = $this->postJson('/api/admin/providers/slotegrator/validation');
        $response
            ->assertStatus(202)
            ->assertJsonPath('data.resource', SlotegratorSyncRun::RESOURCE_VALIDATION)
            ->assertJsonPath('data.status', SlotegratorSyncRun::STATUS_QUEUED)
            ->assertJsonPath('data.meta.session.id', $session->id);

        $runId = (int) $response->json('data.id');
        $this->assertDatabaseHas('slotegrator_sync_runs', [
            'id' => $runId,
            'resource' => SlotegratorSyncRun::RESOURCE_VALIDATION,
            'status' => SlotegratorSyncRun::STATUS_QUEUED,
        ], 'slotegrator');

        Queue::assertPushed(RunSlotegratorValidationJob::class, fn (RunSlotegratorValidationJob $job) => true);
    }

    public function test_admin_gets_existing_active_validation_run(): void
    {
        $this->actingAsAdmin();
        $this->createSlotegratorProvider();
        $session = $this->createEligibleRealSession();

        $run = SlotegratorSyncRun::query()->create([
            'resource' => SlotegratorSyncRun::RESOURCE_VALIDATION,
            'status' => SlotegratorSyncRun::STATUS_RUNNING,
            'mode' => 'manual',
            'per_page' => 1,
            'current_page' => 1,
            'processed_items' => 0,
            'total_items' => 1,
            'failed_items' => 0,
            'meta' => [
                'session' => [
                    'id' => $session->id,
                ],
                'success' => null,
                'log' => [],
            ],
        ]);

        $this->postJson('/api/admin/providers/slotegrator/validation')
            ->assertStatus(202)
            ->assertJsonPath('data.id', $run->id)
            ->assertJsonPath('data.status', SlotegratorSyncRun::STATUS_RUNNING);
    }
}
