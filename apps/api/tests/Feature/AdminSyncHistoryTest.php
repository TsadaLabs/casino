<?php

namespace Tests\Feature;

use App\Models\CatalogSyncRun;
use App\Models\Game;
use App\Models\GamingDbxGame;
use App\Models\GamingDbxStudio;
use App\Models\Provider;
use App\Models\SlotegratorGame;
use App\Models\SlotegratorSyncRun;
use App\Models\SlotegratorTag;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class AdminSyncHistoryTest extends CatalogTestCase
{
    public function test_cached_provider_catalogs_include_only_the_public_resource_fields(): void
    {
        $base = '/api/admin/providers/';
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->withToken($admin->createToken('fixture')->plainTextToken);
        $this->getJson($base.'slotegrator/tags')->assertOk()->assertJsonPath('meta.sync', null);
        $game = Game::factory()->create(['name' => 'Local fixture']);
        foreach (['games', 'tags'] as $i => $resource) {
            SlotegratorSyncRun::create(['status' => 'completed', 'mode' => 'full', 'resource' => $resource,
                'current_page' => 1, 'per_page' => 20, 'processed_items' => 2, 'total_items' => 2]);
            $common = ['source_payload_hash' => hash('sha256', $resource), 'synced_at' => now()];
            $studio = GamingDbxStudio::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'slug' => 'studio-'.$i,
                'name' => 'Studio '.$i, 'is_active' => ! $i, 'social_links' => ['test']] + $common);
            GamingDbxGame::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'studio_uuid' => $studio->uuid,
                'name' => 'Demo '.$i, 'slug' => 'demo-'.$i, 'public_slug' => 'public-'.$i, 'is_active' => ! $i,
                'game_type' => $i ? 'slots' : 'live', 'vertical_image_variants' => ['fixture']] + $common);
            SlotegratorGame::create(['game_id' => $i ? null : $game->id, 'uuid' => 'fixture-'.$i,
                'name' => 'Remote '.$i, 'provider' => 'Studio', 'type' => 'slots', 'is_active' => ! $i, 'parameters' => ['test']] + $common);
            SlotegratorTag::create(['code' => 'tag-'.$i, 'label' => 'Example '.$i, 'category' => ['test']] + $common);
        }
        foreach (['gamingdbx/games', 'gamingdbx/studios', 'slotegrator/games', 'slotegrator/tags'] as $path) {
            $first = $this->getJson($base.$path.'?per_page=1')->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonMissingPath('data.0.source_payload_hash');
            $cursor = $first->json('meta.next_cursor');
            if (str_starts_with($path, 'slotegrator')) {
                $first->assertJsonPath('meta.sync.resource', basename($path));
                $cursor = $cursor[0];
            }
            $this->getJson($base.$path.'?per_page=1&cursor='.$cursor)->assertOk()->assertJsonCount(1, 'data');
            $this->getJson($base.$path.'?search=not-here')->assertOk()->assertJsonCount(0, 'data');
        }
        $this->getJson($base.'gamingdbx/games?search=PUBLIC&game_type=slots')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($base.'gamingdbx/studios?is_active=0')->assertOk()->assertJsonPath('data.0.name', 'Studio 1');
        $this->getJson($base.'slotegrator/games?provider=stud&uuid=fixture&type=slots&is_active=1')
            ->assertOk()->assertJsonPath('data.0.game_name', 'Local fixture');
        $this->getJson($base.'slotegrator/tags?code=tag&label=Example%201')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($base.'slotegrator/games?is_active=bad')->assertUnprocessable();
    }

    public function test_sync_runs_are_scoped_to_the_provider_and_resource(): void
    {
        $base = '/api/admin/providers/';
        $path = $base.'gamingdbx/sync-runs';
        $this->getJson($path)->assertUnauthorized();
        $player = User::factory()->create(['role' => 'player']);
        $this->withToken($player->createToken('fixture')->plainTextToken);
        $this->getJson($base.'slotegrator/sync-runs')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->withToken($admin->createToken('fixture')->plainTextToken);
        $this->getJson($path)->assertOk()->assertJsonCount(0, 'data');
        $provider = Provider::where('slug', 'gamingdbx')->sole();
        $other = Provider::factory()->create(['slug' => 'other', 'type' => Provider::TYPE_CATALOG]);
        $attrs = ['status' => 'running', 'mode' => 'full', 'per_page' => 10, 'processed_items' => 2,
            'total_items' => 3, 'started_at' => now(), 'meta' => ['step' => 'catalog']];
        $wrong = CatalogSyncRun::create(['provider_id' => $other->id] + $attrs);
        $run = CatalogSyncRun::create(['provider_id' => $provider->id, 'snapshot_cursor' => 'fixture'] + $attrs);
        CatalogSyncRun::create(['provider_id' => $provider->id, 'status' => 'completed']);
        $this->getJson($path.'/'.$wrong->id)->assertNotFound();
        $this->getJson($path.'/999999')->assertNotFound();
        $this->getJson($path.'/'.$run->id)->assertOk()->assertJsonPath('data.progress_percent', 66)
            ->assertJsonPath('data.has_snapshot_cursor', true)->assertJsonMissingPath('data.snapshot_cursor');
        $first = $this->getJson($path.'?per_page=1')->assertOk()->assertJsonPath('data.0.progress_percent', 100);
        $second = $this->getJson($path.'?per_page=1&cursor='.$first->json('meta.next_cursor'))
            ->assertOk()->assertJsonPath('data.0.id', $run->id)->assertJsonPath('meta.next_cursor', null);
        $this->getJson($path.'?per_page=1&cursor='.$second->json('meta.prev_cursor'))->assertOk()
            ->assertJsonPath('data.0.progress_percent', 100);

        $earlier = SlotegratorSyncRun::create(['resource' => 'games', 'current_page' => 1] + $attrs);
        foreach (['games' => 'sync-runs', 'tags' => 'tags/sync-runs', 'catalog-link' => 'catalog-link-runs'] as $resource => $suffix) {
            $endpoint = $base.'slotegrator/'.$suffix;
            $item = SlotegratorSyncRun::create(['resource' => $resource, 'current_page' => 2, 'processed_items' => 4] + $attrs);
            $this->getJson($endpoint)->assertOk()->assertJsonCount($resource === 'games' ? 2 : 1, 'data')
                ->assertJsonPath('data.0.id', $item->id);
            $this->getJson($endpoint.'/'.$item->id)->assertOk()->assertJsonPath('data.progress_percent', 100);
            $this->getJson($endpoint.'?per_page=101')->assertUnprocessable();
            $this->getJson($endpoint.'/999999')->assertNotFound();
            $this->getJson($endpoint.'/'.$earlier->id)->assertStatus($resource === 'games' ? 200 : 404);
        }
    }
}
