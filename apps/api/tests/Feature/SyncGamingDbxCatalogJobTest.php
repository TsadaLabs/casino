<?php

namespace Tests\Feature;

use App\Jobs\SyncGamingDbxCatalogJob;
use App\Models\CatalogSyncRun;
use App\Models\Game;
use App\Models\GamingDbxGame;
use App\Models\Provider;
use App\Models\ProviderCredential;
use App\Models\SlotegratorGame;
use App\Services\GamingDbxApiClient;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class SyncGamingDbxCatalogJobTest extends TestCase
{
    use RefreshAllDatabases;

    private function createProvider(): Provider
    {
        $provider = Provider::query()->where('slug', 'gamingdbx')->firstOrFail();
        $provider->update([
            'name' => 'GamingDBX',
            'type' => Provider::TYPE_CATALOG,
            'is_active' => true,
            'config' => [
                'gamingdbx' => [
                    'base_url' => 'https://api.gamingdbx.example.test/v1/catalog',
                    'timeout' => 15,
                    'verify_ssl' => true,
                ],
            ],
        ]);

        ProviderCredential::query()->create([
            'provider_id' => $provider->id,
            'name' => 'api_key',
            'value' => 'secret-key',
        ]);

        return $provider;
    }

    private function studio(string $uuid, string $name, string $slug): array
    {
        return [
            'uuid' => $uuid,
            'name' => $name,
            'slug' => $slug,
            'about' => $name.' profile',
            'website_url' => 'https://'.$slug.'.example.test',
            'logo_url' => 'https://cdn.example.test/'.$slug.'.png',
            'logo_background_color' => '#111111',
            'social_links' => ['linkedin' => null],
            'updated_at' => '2026-08-25T10:00:00Z',
        ];
    }

    private function game(string $uuid, string $studioUuid, string $publicSlug): array
    {
        return [
            'uuid' => $uuid,
            'studio_uuid' => $studioUuid,
            'name' => 'Baccarat',
            'slug' => 'baccarat',
            'public_slug' => $publicSlug,
            'description' => 'A casino game.',
            'game_type' => 'casino',
            'image_url' => '/legacy/baccarat.webp',
            'vertical_image_url' => 'https://assets.gamingdbx.example.test/'.$uuid.'/640x960.webp',
            'vertical_image_variants' => [
                ['width' => 640, 'height' => 960, 'format' => 'webp', 'url' => 'https://assets.gamingdbx.example.test/'.$uuid.'/640x960.webp'],
            ],
            'updated_at' => '2026-08-23T10:00:00Z',
        ];
    }

    public function test_full_sync_imports_duplicate_names_by_studio_and_commits_change_cursor(): void
    {
        $provider = $this->createProvider();
        $run = CatalogSyncRun::query()->create([
            'provider_id' => $provider->id,
            'status' => CatalogSyncRun::STATUS_QUEUED,
            'mode' => CatalogSyncRun::MODE_FULL,
            'per_page' => 250,
        ]);

        $studioA = $this->studio('11111111-1111-4111-8111-111111111111', 'Studio A', 'studio-a');
        $studioB = $this->studio('22222222-2222-4222-8222-222222222222', 'Studio B', 'studio-b');
        $gameA = $this->game('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', $studioA['uuid'], 'baccarat-studio-a');
        $gameB = $this->game('bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb', $studioB['uuid'], 'baccarat-studio-b');

        $client = $this->mock(GamingDbxApiClient::class);
        $client->shouldReceive('fetchManifest')->once()->andReturn([
            'data' => [
                'schema_version' => 1,
                'studios_count' => 2,
                'games_count' => 2,
                'snapshot_cursor' => 'snapshot-1',
            ],
        ]);
        $client->shouldReceive('fetchStudiosPage')->once()->andReturn([
            'data' => [$studioA, $studioB],
            'meta' => ['next_cursor' => null, 'has_more' => false],
        ]);
        $client->shouldReceive('fetchGamesPage')->once()->andReturn([
            'data' => [$gameA, $gameB],
            'meta' => ['next_cursor' => null, 'has_more' => false],
        ]);
        $client->shouldReceive('fetchChangesPage')->once()->withArgs(fn ($config, $key, $cursor, ...$rest): bool => $key === 'secret-key' && $cursor === 'snapshot-1')->andReturn([
            'data' => [],
            'meta' => ['next_cursor' => 'cursor-2', 'has_more' => false],
        ]);

        app()->call([new SyncGamingDbxCatalogJob($run->id), 'handle']);

        $run->refresh();
        $this->assertSame(CatalogSyncRun::STATUS_COMPLETED, $run->status);
        $this->assertSame('cursor-2', $run->committed_cursor);
        $this->assertSame(2, (int) ($run->meta['created_publishers'] ?? 0));
        $this->assertSame(2, (int) ($run->meta['created_games'] ?? 0));

        $games = Game::query()->where('name', 'Baccarat')->orderBy('id')->get();
        $this->assertCount(2, $games);
        $this->assertNotSame($games[0]->publisher_id, $games[1]->publisher_id);
        $this->assertSame(['baccarat-studio-a', 'baccarat-studio-b'], $games->pluck('slug')->sort()->values()->all());
        $this->assertTrue($games->every(fn (Game $game): bool => $game->is_active));
        $this->assertFalse(SlotegratorGame::query()->whereIn('game_id', $games->pluck('id'))->exists());
        $this->assertNull($games[0]->provider_id);
        $games[0]->load('images.variants');
        $this->assertStringStartsWith('https://assets.gamingdbx.example.test/', (string) $games[0]->primaryImageUrl());
        $this->assertSame(640, $games[0]->primaryImage()?->variants->first()?->width);
    }

    public function test_upsert_reactivates_a_gamingdbx_managed_game_without_slotegrator_link(): void
    {
        $provider = $this->createProvider();
        $run = CatalogSyncRun::query()->create([
            'provider_id' => $provider->id,
            'status' => CatalogSyncRun::STATUS_RUNNING,
            'mode' => CatalogSyncRun::MODE_FULL,
        ]);
        $studio = $this->studio('11111111-1111-4111-8111-111111111111', 'Studio A', 'studio-a');
        $gamePayload = $this->game('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', $studio['uuid'], 'baccarat-studio-a');
        $meta = [
            'created_studios' => 0,
            'updated_studios' => 0,
            'created_source_games' => 0,
            'updated_source_games' => 0,
            'created_publishers' => 0,
            'created_games' => 0,
            'matched_games' => 0,
            'created_categories' => 0,
        ];
        $projector = app(\App\Services\GamingDbxCatalogProjector::class);

        $projector->upsertStudio($studio, $run->id, $meta);
        $source = $projector->upsertGame($gamePayload, $run->id, $meta);
        $game = Game::query()->findOrFail($source->game_id);
        $game->update(['is_active' => false]);

        $projector->upsertGame($gamePayload, $run->id, $meta);

        $this->assertTrue($game->refresh()->is_active);
        $this->assertFalse($game->slotegratorGames()->exists());
    }

    public function test_incremental_delete_keeps_game_active_when_slotegrator_link_exists(): void
    {
        $provider = $this->createProvider();
        $fullRun = CatalogSyncRun::query()->create([
            'provider_id' => $provider->id,
            'status' => CatalogSyncRun::STATUS_COMPLETED,
            'mode' => CatalogSyncRun::MODE_FULL,
            'committed_cursor' => 'cursor-2',
        ]);

        $publisher = \App\Models\Publisher::query()->create([
            'name' => 'Studio A',
            'slug' => 'studio-a',
        ]);
        $game = Game::query()->create([
            'publisher_id' => $publisher->id,
            'name' => 'Baccarat',
            'slug' => 'baccarat-studio-a',
            'is_active' => true,
        ]);
        GamingDbxGame::query()->create([
            'uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'studio_uuid' => '11111111-1111-4111-8111-111111111111',
            'game_id' => $game->id,
            'last_seen_run_id' => $fullRun->id,
            'is_game_managed' => true,
            'name' => 'Baccarat',
            'slug' => 'baccarat',
            'public_slug' => 'baccarat-studio-a',
            'is_active' => true,
            'source_payload_hash' => str_repeat('a', 64),
        ]);
        SlotegratorGame::query()->create([
            'game_id' => $game->id,
            'uuid' => 'slotegrator-game-uuid',
            'name' => 'Baccarat',
            'is_active' => true,
        ]);

        $run = CatalogSyncRun::query()->create([
            'provider_id' => $provider->id,
            'status' => CatalogSyncRun::STATUS_QUEUED,
            'mode' => CatalogSyncRun::MODE_INCREMENTAL,
            'per_page' => 250,
        ]);

        $client = $this->mock(GamingDbxApiClient::class);
        $client->shouldReceive('fetchChangesPage')->once()->withArgs(fn ($config, $key, $cursor, ...$rest): bool => $cursor === 'cursor-2')->andReturn([
            'data' => [[
                'action' => 'delete',
                'resource_type' => 'game',
                'uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            ]],
            'meta' => ['next_cursor' => 'cursor-3', 'has_more' => false],
        ]);

        app()->call([new SyncGamingDbxCatalogJob($run->id), 'handle']);

        $this->assertSame(CatalogSyncRun::STATUS_COMPLETED, $run->refresh()->status);
        $this->assertSame('cursor-3', $run->committed_cursor);
        $this->assertFalse(GamingDbxGame::query()->firstOrFail()->is_active);
        $this->assertTrue($game->refresh()->is_active);
    }

    public function test_cancelled_queued_run_never_calls_gamingdbx(): void
    {
        $provider = $this->createProvider();
        $run = CatalogSyncRun::query()->create([
            'provider_id' => $provider->id,
            'status' => CatalogSyncRun::STATUS_CANCELLING,
            'mode' => CatalogSyncRun::MODE_FULL,
            'cancelled_at' => now(),
        ]);

        $client = $this->mock(GamingDbxApiClient::class);
        $client->shouldNotReceive('fetchManifest');
        $client->shouldNotReceive('fetchStudiosPage');
        $client->shouldNotReceive('fetchGamesPage');
        $client->shouldNotReceive('fetchChangesPage');

        app()->call([new SyncGamingDbxCatalogJob($run->id), 'handle']);

        $this->assertSame(CatalogSyncRun::STATUS_CANCELLED, $run->refresh()->status);
        $this->assertNotNull($run->finished_at);
    }
}
