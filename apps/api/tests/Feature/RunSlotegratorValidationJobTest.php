<?php

namespace Tests\Feature;

use App\Jobs\RunSlotegratorValidationJob;
use App\Models\Currency;
use App\Models\Game;
use App\Models\Provider;
use App\Models\Session;
use App\Models\SlotegratorSyncRun;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class RunSlotegratorValidationJobTest extends TestCase
{
    use RefreshAllDatabases;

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

    private function createValidationRun(Session $session): SlotegratorSyncRun
    {
        return SlotegratorSyncRun::query()->create([
            'resource' => SlotegratorSyncRun::RESOURCE_VALIDATION,
            'status' => SlotegratorSyncRun::STATUS_QUEUED,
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
    }

    public function test_job_completes_validation_run_and_stores_result_log(): void
    {
        $this->createSlotegratorProvider();
        $session = $this->createEligibleRealSession();
        $run = $this->createValidationRun($session);

        Http::fake([
            'https://slotegrator.example.test/api/index.php/v1/self-validate*' => Http::response([
                'success' => true,
                'log' => [
                    'Validation started',
                    'Bet request passed',
                ],
            ], 200),
        ]);

        app()->call([new RunSlotegratorValidationJob($run->id), 'handle']);

        $run->refresh();

        $this->assertSame(SlotegratorSyncRun::STATUS_COMPLETED, $run->status);
        $this->assertSame(true, data_get($run->meta, 'success'));
        $this->assertSame('Validation started', data_get($run->meta, 'log.0'));
        $this->assertSame($session->id, data_get($run->meta, 'session.id'));
    }

    public function test_job_marks_validation_run_failed_when_upstream_fails(): void
    {
        $this->createSlotegratorProvider();
        $session = $this->createEligibleRealSession();
        $run = $this->createValidationRun($session);

        Http::fake([
            'https://slotegrator.example.test/api/index.php/v1/self-validate*' => Http::response([
                'message' => 'Provider unavailable',
            ], 500),
        ]);

        app()->call([new RunSlotegratorValidationJob($run->id), 'handle']);

        $run->refresh();

        $this->assertSame(SlotegratorSyncRun::STATUS_FAILED, $run->status);
        $this->assertSame(false, data_get($run->meta, 'success'));
        $this->assertSame([], data_get($run->meta, 'log'));
        $this->assertStringContainsString('/self-validate', (string) $run->last_error);
    }
}
