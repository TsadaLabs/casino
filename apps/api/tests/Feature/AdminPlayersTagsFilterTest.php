<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserTag;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class AdminPlayersTagsFilterTest extends CatalogTestCase
{
    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create([
            'role' => 'admin', 'email_verified_at' => now(),
        ]);

        $this->withToken($admin->createToken('fixture')->plainTextToken);

        return $admin;
    }

    public function test_admin_players_index_includes_tags_and_can_filter_by_tag_id(): void
    {
        $this->actingAsAdmin();

        $tagA = Tag::query()->create([
            'code' => 'vip_candidate',
            'name' => 'VIP Candidate',
            'is_active' => true,
        ]);
        $tagB = Tag::query()->create([
            'code' => 'inactive_14d',
            'name' => 'Inactive 14d',
            'is_active' => true,
        ]);

        $playerWithTag = User::factory()->create([
            'role' => 'player',
            'email' => 'with-tag@example.com',
        ]);
        $playerWithoutTag = User::factory()->create([
            'role' => 'player',
            'email' => 'without-tag@example.com',
        ]);

        UserTag::query()->create([
            'user_id' => $playerWithTag->id,
            'tag_id' => $tagA->id,
            'assigned_at' => now(),
            'source_type' => 'manual',
        ]);

        UserTag::query()->create([
            'user_id' => $playerWithoutTag->id,
            'tag_id' => $tagB->id,
            'assigned_at' => now()->subDay(),
            'removed_at' => now(),
            'source_type' => 'manual',
        ]);

        $response = $this->getJson('/api/admin/players?tag_id='.$tagA->id.'&per_page=50');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $playerWithTag->id);
        $response->assertJsonPath('data.0.tags.0.code', 'vip_candidate');
    }

    public function test_admin_players_index_can_filter_by_tag_code(): void
    {
        $this->actingAsAdmin();

        $tagA = Tag::query()->create([
            'code' => 'bonus_hunter',
            'name' => 'Bonus Hunter',
            'is_active' => true,
        ]);
        $tagB = Tag::query()->create([
            'code' => 'high_roller',
            'name' => 'High Roller',
            'is_active' => true,
        ]);

        $playerA = User::factory()->create(['role' => 'player']);
        $playerB = User::factory()->create(['role' => 'player']);

        UserTag::query()->create([
            'user_id' => $playerA->id,
            'tag_id' => $tagA->id,
            'assigned_at' => now(),
            'source_type' => 'manual',
        ]);

        UserTag::query()->create([
            'user_id' => $playerB->id,
            'tag_id' => $tagB->id,
            'assigned_at' => now(),
            'source_type' => 'manual',
        ]);

        $response = $this->getJson('/api/admin/players?tag_code=bonus_hunter&per_page=50');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $playerA->id);
        $response->assertJsonPath('data.0.tags.0.code', 'bonus_hunter');
    }

    public function test_admin_players_index_includes_country_data_when_available(): void
    {
        $this->actingAsAdmin();

        $country = Country::query()->create([
            'code' => 'CY',
            'name' => 'Cyprus',
            'phone_code' => '+357',
            'is_restricted' => false,
            'is_enabled' => true,
            'sort_order' => 1,
        ]);

        $player = User::factory()->create([
            'role' => 'player',
            'country_id' => $country->id,
        ]);

        $response = $this->getJson('/api/admin/players?per_page=50');

        $response->assertOk();
        $response->assertJsonPath('data.0.id', $player->id);
        $response->assertJsonPath('data.0.country.code', 'CY');
        $response->assertJsonPath('data.0.country.name', 'Cyprus');
    }
}
