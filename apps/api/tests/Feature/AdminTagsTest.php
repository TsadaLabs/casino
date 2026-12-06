<?php

namespace Tests\Feature;

use App\Models\Rule;
use App\Models\RuleExecution;
use App\Models\RuleTagOutcome;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserTag;
use App\Support\Events\EventType;
use App\Support\Rules\RuleTypes;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class AdminTagsTest extends TestCase
{
    use RefreshAllDatabases;

    /**
     * @return array<string, mixed>
     */
    private function unifiedEventFieldCondition(string $eventType): array
    {
        return [
            'id' => 'cond.event_field.'.$eventType,
            'type' => 'event_field',
            'enabled' => true,
            'negate' => false,
            'params' => [
                'field' => 'event_type',
                'operator' => 'equals',
                'value' => $eventType,
            ],
        ];
    }

    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        Sanctum::actingAs($admin);

        return $admin;
    }

    public function test_guest_cannot_access_tag_endpoints(): void
    {
        $this->getJson('/api/admin/tags')->assertUnauthorized();
        $this->postJson('/api/admin/tags', [])->assertUnauthorized();
        $this->deleteJson('/api/admin/tags/1')->assertUnauthorized();
        $this->getJson('/api/admin/rule-tag-outcomes')->assertUnauthorized();
        $this->getJson('/api/admin/user-tags')->assertUnauthorized();
    }

    public function test_non_admin_cannot_access_tag_endpoints(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $tag = Tag::query()->create([
            'code' => 'non_admin_tag',
            'name' => 'Non Admin Tag',
            'is_active' => true,
        ]);
        Sanctum::actingAs($player);

        $this->getJson('/api/admin/tags')->assertForbidden();
        $this->postJson('/api/admin/tags', [])->assertForbidden();
        $this->deleteJson('/api/admin/tags/'.$tag->id)->assertForbidden();
        $this->getJson('/api/admin/rule-tag-outcomes')->assertForbidden();
        $this->getJson('/api/admin/user-tags')->assertForbidden();
    }

    public function test_admin_can_create_and_delete_unused_tag(): void
    {
        $this->actingAsAdmin();

        $create = $this->postJson('/api/admin/tags', [
            'code' => 'manual_new_tag',
            'name' => 'Manual New Tag',
            'description' => 'Created from admin page',
            'is_active' => true,
        ]);

        $create->assertCreated();
        $create->assertJsonPath('data.code', 'manual_new_tag');

        $tagId = (int) $create->json('data.id');
        $this->assertDatabaseHas('tags', [
            'id' => $tagId,
            'code' => 'manual_new_tag',
        ]);

        $delete = $this->deleteJson('/api/admin/tags/'.$tagId);
        $delete->assertOk();
        $delete->assertJsonPath('meta.deleted', true);

        $this->assertSoftDeleted('tags', [
            'id' => $tagId,
        ]);
    }

    public function test_admin_cannot_delete_tag_with_active_assignments(): void
    {
        $this->actingAsAdmin();

        $player = User::factory()->create(['role' => 'player']);
        $tag = Tag::query()->create([
            'code' => 'assigned_tag',
            'name' => 'Assigned Tag',
            'is_active' => true,
        ]);

        UserTag::query()->create([
            'user_id' => $player->id,
            'tag_id' => $tag->id,
            'assigned_at' => now(),
            'source_type' => RuleTypes::TAG_SOURCE_MANUAL,
        ]);

        $response = $this->deleteJson('/api/admin/tags/'.$tag->id);

        $response->assertStatus(422);
        $response->assertJsonPath('error_code', 'tags.delete.active_assignments');
    }

    public function test_admin_can_list_tags_and_filter_by_is_active(): void
    {
        $this->actingAsAdmin();

        Tag::query()->create([
            'code' => 'vip_candidate',
            'name' => 'VIP Candidate',
            'is_active' => true,
        ]);

        Tag::query()->create([
            'code' => 'old_tag',
            'name' => 'Old Tag',
            'is_active' => false,
        ]);

        $response = $this->getJson('/api/admin/tags?is_active=1');
        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.code', 'vip_candidate');
    }

    public function test_admin_can_list_rule_tag_outcomes_and_user_tags(): void
    {
        $this->actingAsAdmin();

        $player = User::factory()->create(['role' => 'player']);
        $tag = Tag::query()->create([
            'code' => 'inactive_14d',
            'name' => 'Inactive 14d',
            'is_active' => true,
        ]);
        $rule = Rule::query()->create([
            'name' => 'Rule For Tags',
            'code' => 'rule.for.tags',
            'entity_type' => RuleTypes::ENTITY_USER,
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'conditions_json' => $this->unifiedEventFieldCondition(EventType::AUTH_PLAYER_LOGIN),
            'is_active' => true,
            'priority' => 1,
            'cooldown_seconds' => 0,
        ]);

        $outcome = RuleTagOutcome::query()->create([
            'rule_id' => $rule->id,
            'tag_id' => $tag->id,
            'operation' => RuleTypes::TAG_OPERATION_ASSIGN,
            'is_active' => true,
        ]);

        $execution = RuleExecution::query()->create([
            'rule_id' => $rule->id,
            'user_id' => $player->id,
            'event_id' => null,
            'status' => RuleTypes::STATUS_MATCHED,
            'matched_at' => now(),
            'context_json' => ['matched' => true],
            'dedupe_key' => 'admin.tags.test.'.$rule->id.'.'.$player->id,
        ]);

        UserTag::query()->create([
            'user_id' => $player->id,
            'tag_id' => $tag->id,
            'source_type' => RuleTypes::TAG_SOURCE_RULE,
            'source_id' => $rule->id,
            'rule_execution_id' => $execution->id,
            'assigned_at' => now(),
        ]);

        $outcomesResponse = $this->getJson('/api/admin/rule-tag-outcomes?rule_id='.$rule->id.'&operation='.RuleTypes::TAG_OPERATION_ASSIGN);
        $outcomesResponse->assertOk();
        $outcomesResponse->assertJsonCount(1, 'data');
        $outcomesResponse->assertJsonPath('data.0.id', $outcome->id);
        $outcomesResponse->assertJsonPath('data.0.tag.code', 'inactive_14d');

        $userTagsResponse = $this->getJson('/api/admin/user-tags?user_id='.$player->id.'&is_active=1');
        $userTagsResponse->assertOk();
        $userTagsResponse->assertJsonCount(1, 'data');
        $userTagsResponse->assertJsonPath('data.0.tag.code', 'inactive_14d');
        $userTagsResponse->assertJsonPath('data.0.rule_execution_id', $execution->id);
    }
}
