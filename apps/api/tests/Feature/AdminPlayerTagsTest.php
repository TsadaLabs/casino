<?php

namespace Tests\Feature;

use App\Models\Tag;
use App\Models\User;
use App\Models\UserTag;
use App\Support\Rules\RuleTypes;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class AdminPlayerTagsTest extends TestCase
{
    use RefreshAllDatabases;

    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        Sanctum::actingAs($admin);

        return $admin;
    }

    public function test_guest_cannot_access_player_tags_endpoints(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $tag = Tag::query()->create([
            'code' => 'vip_candidate',
            'name' => 'VIP Candidate',
            'is_active' => true,
        ]);

        $this->getJson('/api/admin/players/'.$player->id.'/tags')->assertUnauthorized();
        $this->postJson('/api/admin/players/'.$player->id.'/tags', ['tag_id' => $tag->id])->assertUnauthorized();
        $this->deleteJson('/api/admin/players/'.$player->id.'/tags/'.$tag->id)->assertUnauthorized();
    }

    public function test_admin_can_assign_and_remove_player_tag(): void
    {
        $admin = $this->actingAsAdmin();
        $player = User::factory()->create(['role' => 'player']);
        $tag = Tag::query()->create([
            'code' => 'inactive_14d',
            'name' => 'Inactive 14d',
            'is_active' => true,
        ]);

        $assignResponse = $this->postJson('/api/admin/players/'.$player->id.'/tags', [
            'tag_id' => $tag->id,
        ]);

        $assignResponse->assertOk();
        $assignResponse->assertJsonPath('meta.applied', true);
        $assignResponse->assertJsonPath('data.tag.code', 'inactive_14d');

        $this->assertDatabaseHas('user_tags', [
            'user_id' => $player->id,
            'tag_id' => $tag->id,
            'source_type' => RuleTypes::TAG_SOURCE_MANUAL,
            'source_id' => $admin->id,
        ]);

        $listResponse = $this->getJson('/api/admin/players/'.$player->id.'/tags');
        $listResponse->assertOk();
        $listResponse->assertJsonCount(1, 'data');
        $listResponse->assertJsonPath('data.0.tag.code', 'inactive_14d');

        $removeResponse = $this->deleteJson('/api/admin/players/'.$player->id.'/tags/'.$tag->id);
        $removeResponse->assertOk();
        $removeResponse->assertJsonPath('meta.applied', true);

        $this->assertDatabaseHas('user_tags', [
            'user_id' => $player->id,
            'tag_id' => $tag->id,
            'removed_source_type' => RuleTypes::TAG_SOURCE_MANUAL,
            'removed_source_id' => $admin->id,
        ]);
    }

    public function test_remove_missing_tag_is_safe_noop(): void
    {
        $this->actingAsAdmin();
        $player = User::factory()->create(['role' => 'player']);
        $tag = Tag::query()->create([
            'code' => 'bonus_hunter',
            'name' => 'Bonus Hunter',
            'is_active' => true,
        ]);

        $response = $this->deleteJson('/api/admin/players/'.$player->id.'/tags/'.$tag->id);

        $response->assertOk();
        $response->assertJsonPath('meta.applied', false);
        $response->assertJsonPath('meta.reason', 'not_assigned');

        $this->assertSame(0, UserTag::query()->count());
    }
}
