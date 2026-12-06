<?php

namespace Tests\Feature;

use App\Jobs\SyncSlotegratorGamesJob;
use App\Models\Provider;
use App\Models\SlotegratorGame;
use App\Models\SlotegratorSyncRun;
use App\Services\SlotegratorApiClient;
use RuntimeException;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class SyncSlotegratorGamesJobTest extends TestCase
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
                    'base_url' => 'https://slotegrator.example.test/api/v1',
                    'merchant_id' => 'merchant-id',
                    'merchant_key' => 'merchant-key',
                    'timeout' => 10,
                    'verify_ssl' => false,
                ],
            ],
        ]);
    }

    private function createGamesSyncRun(): SlotegratorSyncRun
    {
        return SlotegratorSyncRun::query()->create([
            'resource' => SlotegratorSyncRun::RESOURCE_GAMES,
            'status' => SlotegratorSyncRun::STATUS_QUEUED,
            'per_page' => 50,
            'current_page' => 1,
            'processed_items' => 0,
            'total_items' => 0,
            'failed_items' => 0,
            'meta' => [],
        ]);
    }

    public function test_successful_sync_deactivates_games_missing_in_provider_feed(): void
    {
        $this->createSlotegratorProvider();
        $run = $this->createGamesSyncRun();

        SlotegratorGame::query()->create([
            'uuid' => 'uuid-present',
            'name' => 'Present Game',
            'is_active' => true,
        ]);

        SlotegratorGame::query()->create([
            'uuid' => 'uuid-missing',
            'name' => 'Missing Game',
            'is_active' => true,
        ]);

        $client = $this->mock(SlotegratorApiClient::class);
        $client->shouldReceive('fetchGamesPage')
            ->once()
            ->andReturn([
                'items' => [
                    [
                        'uuid' => 'uuid-present',
                        'name' => 'Present Game Updated',
                    ],
                ],
                '_meta' => [
                    'currentPage' => 1,
                    'pageCount' => 1,
                    'perPage' => 50,
                    'totalCount' => 1,
                ],
            ]);

        app()->call([new SyncSlotegratorGamesJob($run->id), 'handle']);

        $run->refresh();

        $this->assertSame(SlotegratorSyncRun::STATUS_COMPLETED, $run->status);
        $this->assertSame(1, (int) ($run->meta['deactivated_items'] ?? 0));

        $this->assertDatabaseHas('slotegrator_games', [
            'uuid' => 'uuid-present',
            'is_active' => true,
            'name' => 'Present Game Updated',
        ], 'slotegrator');

        $this->assertDatabaseHas('slotegrator_games', [
            'uuid' => 'uuid-missing',
            'is_active' => false,
        ], 'slotegrator');
    }

    public function test_successful_sync_reactivates_game_when_it_reappears(): void
    {
        $this->createSlotegratorProvider();
        $run = $this->createGamesSyncRun();

        SlotegratorGame::query()->create([
            'uuid' => 'uuid-returned',
            'name' => 'Old Name',
            'is_active' => false,
        ]);

        $client = $this->mock(SlotegratorApiClient::class);
        $client->shouldReceive('fetchGamesPage')
            ->once()
            ->andReturn([
                'items' => [
                    [
                        'uuid' => 'uuid-returned',
                        'name' => 'Returned Name',
                    ],
                ],
                '_meta' => [
                    'currentPage' => 1,
                    'pageCount' => 1,
                    'perPage' => 50,
                    'totalCount' => 1,
                ],
            ]);

        app()->call([new SyncSlotegratorGamesJob($run->id), 'handle']);

        $run->refresh();

        $this->assertSame(SlotegratorSyncRun::STATUS_COMPLETED, $run->status);
        $this->assertSame(0, (int) ($run->meta['deactivated_items'] ?? 0));

        $this->assertDatabaseHas('slotegrator_games', [
            'uuid' => 'uuid-returned',
            'name' => 'Returned Name',
            'is_active' => true,
        ], 'slotegrator');
    }

    public function test_failed_sync_does_not_deactivate_existing_active_games(): void
    {
        $this->createSlotegratorProvider();
        $run = $this->createGamesSyncRun();

        SlotegratorGame::query()->create([
            'uuid' => 'uuid-stays-active',
            'name' => 'Keep Active',
            'is_active' => true,
        ]);

        $client = $this->mock(SlotegratorApiClient::class);
        $client->shouldReceive('fetchGamesPage')
            ->once()
            ->andThrow(new RuntimeException('upstream failed'));

        app()->call([new SyncSlotegratorGamesJob($run->id), 'handle']);

        $run->refresh();

        $this->assertSame(SlotegratorSyncRun::STATUS_FAILED, $run->status);

        $this->assertDatabaseHas('slotegrator_games', [
            'uuid' => 'uuid-stays-active',
            'is_active' => true,
        ], 'slotegrator');
    }
}
