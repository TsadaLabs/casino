<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Rule;
use App\Models\RuleExecution;
use App\Models\User;
use App\Support\Events\EventType;
use App\Support\Rules\RuleTypes;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class AdminRulesTest extends TestCase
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

    public function test_guest_cannot_access_rules_endpoints(): void
    {
        $this->getJson('/api/admin/rules')->assertUnauthorized();
        $this->postJson('/api/admin/rules', [])->assertUnauthorized();
        $this->getJson('/api/admin/rules/1')->assertUnauthorized();
        $this->putJson('/api/admin/rules/1', [])->assertUnauthorized();
        $this->deleteJson('/api/admin/rules/1')->assertUnauthorized();
        $this->postJson('/api/admin/rules/1/restore', [])->assertUnauthorized();
        $this->getJson('/api/admin/rule-executions')->assertUnauthorized();
    }

    public function test_non_admin_cannot_access_rules_endpoints(): void
    {
        $rule = Rule::query()->create([
            'name' => 'Existing Rule',
            'code' => 'existing_rule_non_admin',
            'entity_type' => RuleTypes::ENTITY_USER,
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'conditions_json' => $this->unifiedEventFieldCondition(EventType::AUTH_PLAYER_LOGIN),
            'is_active' => true,
            'priority' => 10,
            'cooldown_seconds' => 0,
        ]);

        $user = User::factory()->create(['role' => 'player']);
        Sanctum::actingAs($user);

        $this->getJson('/api/admin/rules')->assertForbidden();
        $this->postJson('/api/admin/rules', [])->assertForbidden();
        $this->getJson('/api/admin/rules/'.$rule->id)->assertForbidden();
        $this->putJson('/api/admin/rules/'.$rule->id, [])->assertForbidden();
        $this->deleteJson('/api/admin/rules/'.$rule->id)->assertForbidden();
        $this->postJson('/api/admin/rules/'.$rule->id.'/restore', [])->assertForbidden();
        $this->getJson('/api/admin/rule-executions')->assertForbidden();
    }

    public function test_admin_can_show_create_and_update_rule(): void
    {
        $this->actingAsAdmin();

        $createResponse = $this->postJson('/api/admin/rules', [
            'name' => 'UI Created Rule',
            'code' => 'ui_created_rule',
            'description' => 'Created from rule form',
            'entity_type' => RuleTypes::ENTITY_USER,
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'conditions_json' => $this->unifiedEventFieldCondition(EventType::AUTH_PLAYER_LOGIN),
            'is_active' => true,
            'priority' => 15,
            'cooldown_seconds' => 60,
            'outcome_type' => RuleTypes::OUTCOME_ASSIGN_TAG,
            'outcome_payload_json' => [
                'tag_code' => 'vip_candidate',
            ],
        ]);

        $createResponse->assertCreated();
        $createResponse->assertJsonPath('data.code', 'ui_created_rule');

        $ruleId = (int) $createResponse->json('data.id');

        $showResponse = $this->getJson('/api/admin/rules/'.$ruleId);
        $showResponse->assertOk();
        $showResponse->assertJsonPath('data.id', $ruleId);
        $showResponse->assertJsonPath('data.outcome_type', RuleTypes::OUTCOME_ASSIGN_TAG);

        $updateResponse = $this->putJson('/api/admin/rules/'.$ruleId, [
            'name' => 'UI Updated Rule',
            'code' => 'ui_created_rule',
            'description' => 'Updated from rule form',
            'entity_type' => RuleTypes::ENTITY_USER,
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
            'conditions_json' => $this->unifiedEventFieldCondition(EventType::TRANSACTION_DEPOSIT_INITIATED),
            'is_active' => false,
            'priority' => 25,
            'cooldown_seconds' => 120,
            'outcome_type' => RuleTypes::OUTCOME_REMOVE_TAG,
            'outcome_payload_json' => [
                'tag_code' => 'inactive_14d',
            ],
        ]);

        $updateResponse->assertOk();
        $updateResponse->assertJsonPath('data.name', 'UI Updated Rule');
        $updateResponse->assertJsonPath('data.event_type', EventType::TRANSACTION_DEPOSIT_INITIATED);
        $updateResponse->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('rules', [
            'id' => $ruleId,
            'name' => 'UI Updated Rule',
            'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
            'is_active' => false,
            'priority' => 25,
            'cooldown_seconds' => 120,
        ]);
    }

    public function test_admin_rule_validation_rejects_legacy_conditions_payload(): void
    {
        $this->actingAsAdmin();

        $response = $this->postJson('/api/admin/rules', [
            'name' => 'Legacy Conditions Rule',
            'code' => 'legacy_conditions_rule',
            'entity_type' => RuleTypes::ENTITY_USER,
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'conditions_json' => [
                'type' => 'event_field',
                'field' => 'event_type',
                'operator' => 'equals',
                'value' => EventType::AUTH_PLAYER_LOGIN,
            ],
            'is_active' => true,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['conditions_json']);
    }

    public function test_admin_can_list_rules_and_filter_by_event_type_and_status(): void
    {
        $this->actingAsAdmin();

        Rule::query()->create([
            'name' => 'Rule A',
            'code' => 'rule_a',
            'entity_type' => RuleTypes::ENTITY_USER,
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'conditions_json' => $this->unifiedEventFieldCondition(EventType::AUTH_PLAYER_LOGIN),
            'is_active' => true,
            'priority' => 1,
            'cooldown_seconds' => 0,
        ]);

        Rule::query()->create([
            'name' => 'Rule B',
            'code' => 'rule_b',
            'entity_type' => RuleTypes::ENTITY_USER,
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
            'conditions_json' => $this->unifiedEventFieldCondition(EventType::TRANSACTION_DEPOSIT_INITIATED),
            'is_active' => false,
            'priority' => 2,
            'cooldown_seconds' => 0,
        ]);

        $response = $this->getJson('/api/admin/rules?event_type='.EventType::AUTH_PLAYER_LOGIN.'&is_active=1&per_page=10');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.code', 'rule_a');
        $response->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'name',
                    'code',
                    'entity_type',
                    'trigger_type',
                    'event_type',
                    'conditions_json',
                    'is_active',
                    'priority',
                    'cooldown_seconds',
                    'outcome_type',
                    'outcome_payload_json',
                ],
            ],
            'links' => ['first', 'last', 'prev', 'next'],
            'meta' => ['path', 'per_page', 'next_cursor', 'prev_cursor'],
        ]);
    }

    public function test_admin_can_list_rule_executions_and_filter_by_status_and_rule_id(): void
    {
        $this->actingAsAdmin();

        $player = User::factory()->create(['role' => 'player']);

        $rule = Rule::query()->create([
            'name' => 'Execution Rule',
            'code' => 'execution_rule',
            'entity_type' => RuleTypes::ENTITY_USER,
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'conditions_json' => $this->unifiedEventFieldCondition(EventType::AUTH_PLAYER_LOGIN),
            'is_active' => true,
            'priority' => 1,
            'cooldown_seconds' => 0,
        ]);

        $event = Event::query()->create([
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'user_id' => $player->id,
            'timestamp' => now(),
            'event_details' => ['status' => 'success'],
            'source' => 'tests',
        ]);

        RuleExecution::query()->create([
            'rule_id' => $rule->id,
            'user_id' => $player->id,
            'event_id' => $event->id,
            'status' => RuleTypes::STATUS_MATCHED,
            'matched_at' => now(),
            'context_json' => ['matched' => true],
            'dedupe_key' => 'test:matched:'.$rule->id.':'.$event->id,
        ]);

        RuleExecution::query()->create([
            'rule_id' => $rule->id,
            'user_id' => $player->id,
            'event_id' => $event->id,
            'status' => RuleTypes::STATUS_FAILED,
            'error_message' => 'evaluator failed',
            'context_json' => ['matched' => false],
            'dedupe_key' => 'test:failed:'.$rule->id.':'.$event->id,
        ]);

        $response = $this->getJson('/api/admin/rule-executions?rule_id='.$rule->id.'&status='.RuleTypes::STATUS_MATCHED.'&per_page=10');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.status', RuleTypes::STATUS_MATCHED);
        $response->assertJsonPath('data.0.rule.code', 'execution_rule');
        $response->assertJsonPath('data.0.event.event_type', EventType::AUTH_PLAYER_LOGIN);
        $response->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'rule_id',
                    'user_id',
                    'event_id',
                    'status',
                    'matched_at',
                    'context_json',
                    'error_message',
                    'dedupe_key',
                    'rule',
                    'event',
                    'user',
                ],
            ],
            'links' => ['first', 'last', 'prev', 'next'],
            'meta' => ['path', 'per_page', 'next_cursor', 'prev_cursor'],
        ]);
    }

    public function test_admin_can_soft_delete_rule_and_preserve_execution_history(): void
    {
        $this->actingAsAdmin();

        $rule = Rule::query()->create([
            'name' => 'Delete Me',
            'code' => 'delete_me_rule',
            'entity_type' => RuleTypes::ENTITY_USER,
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'conditions_json' => $this->unifiedEventFieldCondition(EventType::AUTH_PLAYER_LOGIN),
            'is_active' => true,
            'priority' => 5,
            'cooldown_seconds' => 0,
        ]);

        $player = User::factory()->create(['role' => 'player']);

        RuleExecution::query()->create([
            'rule_id' => $rule->id,
            'user_id' => $player->id,
            'event_id' => null,
            'status' => RuleTypes::STATUS_MATCHED,
            'matched_at' => now(),
            'context_json' => ['seed' => true],
            'dedupe_key' => 'delete-test:'.$rule->id,
        ]);

        $response = $this->deleteJson('/api/admin/rules/'.$rule->id);
        $response->assertOk();
        $response->assertJsonPath('meta.deleted', true);
        $response->assertJsonPath('meta.rule_id', $rule->id);

        $this->assertSoftDeleted('rules', ['id' => $rule->id]);
        $this->assertDatabaseHas('rule_executions', ['rule_id' => $rule->id]);

        $this->getJson('/api/admin/rules/'.$rule->id)->assertNotFound();

        $listResponse = $this->getJson('/api/admin/rules?search=delete_me_rule');
        $listResponse->assertOk();
        $listResponse->assertJsonCount(0, 'data');
    }

    public function test_admin_can_restore_soft_deleted_rule(): void
    {
        $this->actingAsAdmin();

        $rule = Rule::query()->create([
            'name' => 'Restore Me',
            'code' => 'restore_me_rule',
            'entity_type' => RuleTypes::ENTITY_USER,
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'conditions_json' => $this->unifiedEventFieldCondition(EventType::AUTH_PLAYER_LOGIN),
            'is_active' => true,
            'priority' => 5,
            'cooldown_seconds' => 0,
        ]);

        $rule->delete();

        $response = $this->postJson('/api/admin/rules/'.$rule->id.'/restore', []);
        $response->assertOk();
        $response->assertJsonPath('data.id', $rule->id);

        $this->assertDatabaseHas('rules', [
            'id' => $rule->id,
            'deleted_at' => null,
        ]);

        $this->getJson('/api/admin/rules/'.$rule->id)->assertOk();
    }
}
