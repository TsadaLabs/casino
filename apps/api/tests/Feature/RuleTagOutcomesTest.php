<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Rule;
use App\Models\RuleExecution;
use App\Models\RuleTagOutcome;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserTag;
use App\Support\Events\EventType;
use App\Support\Rules\RuleEngine;
use App\Support\Rules\RuleTypes;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class RuleTagOutcomesTest extends TestCase
{
    use RefreshAllDatabases;

    /**
     * @return array<string, mixed>
     */
    private function eventFieldCondition(string $eventType, string $id = 'cond.event_field.default'): array
    {
        return [
            'id' => $id,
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

    /**
     * @return array<string, mixed>
     */
    private function uniqueEventCondition(string $eventType, int $periodDays, int $maxOccurrences, string $id = 'cond.unique_user_event.default'): array
    {
        return [
            'id' => $id,
            'type' => 'unique_user_event',
            'enabled' => true,
            'negate' => false,
            'params' => [
                'event_type' => $eventType,
                'period' => [
                    'value' => $periodDays,
                    'unit' => 'days',
                ],
                'max_occurrences' => $maxOccurrences,
            ],
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $conditions
     * @return array<string, mixed>
     */
    private function groupCondition(string $operator, array $conditions, string $id = 'cond.group.default'): array
    {
        return [
            'id' => $id,
            'type' => 'group',
            'enabled' => true,
            'negate' => false,
            'params' => [
                'operator' => $operator,
                'conditions' => $conditions,
            ],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['rules.enabled' => true]);
        config(['rules.debug_log_skipped' => false]);
    }

    private function createAlwaysMatchingRule(
        string $code = 'rule.tag.test',
        string $eventType = EventType::AUTH_PLAYER_LOGIN,
    ): Rule
    {
        return Rule::query()->create([
            'name' => 'Tag Test Rule '.$code,
            'code' => $code,
            'entity_type' => RuleTypes::ENTITY_USER,
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => $eventType,
            'conditions_json' => $this->eventFieldCondition($eventType, 'cond.event_field.'.$code),
            'is_active' => true,
            'priority' => 1,
            'cooldown_seconds' => 0,
        ]);
    }

    public function test_rule_matched_assigns_tag_to_user(): void
    {
        $user = User::factory()->create(['role' => 'player']);
        $tag = Tag::query()->create([
            'code' => 'high_activity',
            'name' => 'High Activity',
            'is_active' => true,
        ]);
        $rule = $this->createAlwaysMatchingRule('rule.assign.once');

        RuleTagOutcome::query()->create([
            'rule_id' => $rule->id,
            'tag_id' => $tag->id,
            'operation' => RuleTypes::TAG_OPERATION_ASSIGN,
            'is_active' => true,
        ]);

        $event = Event::query()->create([
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'user_id' => $user->id,
            'timestamp' => now(),
            'event_details' => ['source' => 'test'],
            'source' => 'tests',
        ]);

        app(RuleEngine::class)->processEvent($event);
        $execution = RuleExecution::query()->where('rule_id', $rule->id)->latest('id')->firstOrFail();

        $this->assertDatabaseHas('user_tags', [
            'user_id' => $user->id,
            'tag_id' => $tag->id,
            'source_type' => RuleTypes::TAG_SOURCE_RULE,
            'source_id' => $rule->id,
            'rule_execution_id' => $execution->id,
        ]);
    }

    public function test_repeat_assign_does_not_create_duplicate_active_tag(): void
    {
        $user = User::factory()->create(['role' => 'player']);
        $tag = Tag::query()->create([
            'code' => 'vip_candidate',
            'name' => 'VIP Candidate',
            'is_active' => true,
        ]);
        $rule = $this->createAlwaysMatchingRule('rule.assign.repeat');

        RuleTagOutcome::query()->create([
            'rule_id' => $rule->id,
            'tag_id' => $tag->id,
            'operation' => RuleTypes::TAG_OPERATION_ASSIGN,
            'is_active' => true,
        ]);

        $event1 = Event::query()->create([
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'user_id' => $user->id,
            'timestamp' => now(),
            'event_details' => ['source' => 'test-1'],
            'source' => 'tests',
        ]);

        $event2 = Event::query()->create([
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'user_id' => $user->id,
            'timestamp' => now()->addSecond(),
            'event_details' => ['source' => 'test-2'],
            'source' => 'tests',
        ]);

        app(RuleEngine::class)->processEvent($event1);
        app(RuleEngine::class)->processEvent($event2);

        $this->assertSame(1, UserTag::query()
            ->where('user_id', $user->id)
            ->where('tag_id', $tag->id)
            ->whereNull('removed_at')
            ->count());
    }

    public function test_first_deposit_rule_assigns_depositer_tag_to_player(): void
    {
        $user = User::factory()->create(['role' => 'player']);
        $tag = Tag::query()->create([
            'code' => 'depositer',
            'name' => 'Depositer',
            'is_active' => true,
        ]);

        $rule = Rule::query()->create([
            'name' => 'First Deposit',
            'code' => 'first_deposit_assign_depositer_test',
            'entity_type' => RuleTypes::ENTITY_USER,
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
            'conditions_json' => $this->groupCondition(
                'AND',
                [
                    $this->eventFieldCondition(EventType::TRANSACTION_DEPOSIT_INITIATED, 'cond.event_field.first_deposit'),
                    $this->uniqueEventCondition(EventType::TRANSACTION_DEPOSIT_INITIATED, 36500, 1, 'cond.unique_user_event.first_deposit'),
                ],
                'cond.group.first_deposit'
            ),
            'is_active' => true,
            'priority' => 10,
            'cooldown_seconds' => 0,
        ]);

        RuleTagOutcome::query()->create([
            'rule_id' => $rule->id,
            'tag_id' => $tag->id,
            'operation' => RuleTypes::TAG_OPERATION_ASSIGN,
            'is_active' => true,
        ]);

        $firstDepositEvent = Event::query()->create([
            'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
            'user_id' => $user->id,
            'timestamp' => now(),
            'event_details' => ['amount_minor' => 50000],
            'source' => 'tests',
        ]);

        $firstResult = app(RuleEngine::class)->processEvent($firstDepositEvent);
        $firstExecution = RuleExecution::query()
            ->where('rule_id', $rule->id)
            ->where('event_id', $firstDepositEvent->id)
            ->firstOrFail();

        $this->assertSame(1, $firstResult['matched_count']);
        $this->assertSame(RuleTypes::STATUS_MATCHED, $firstExecution->status);
        $this->assertDatabaseHas('user_tags', [
            'user_id' => $user->id,
            'tag_id' => $tag->id,
            'source_type' => RuleTypes::TAG_SOURCE_RULE,
            'source_id' => $rule->id,
            'rule_execution_id' => $firstExecution->id,
            'removed_at' => null,
        ]);

        $secondDepositEvent = Event::query()->create([
            'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
            'user_id' => $user->id,
            'timestamp' => now()->addSecond(),
            'event_details' => ['amount_minor' => 20000],
            'source' => 'tests',
        ]);

        $secondResult = app(RuleEngine::class)->processEvent($secondDepositEvent);

        $this->assertSame(0, $secondResult['matched_count']);
        $this->assertSame(1, UserTag::query()
            ->where('user_id', $user->id)
            ->where('tag_id', $tag->id)
            ->whereNull('removed_at')
            ->count());
    }

    public function test_remove_outcome_removes_existing_tag(): void
    {
        $user = User::factory()->create(['role' => 'player']);
        $tag = Tag::query()->create([
            'code' => 'inactive_14d',
            'name' => 'Inactive 14d',
            'is_active' => true,
        ]);
        $rule = $this->createAlwaysMatchingRule('rule.remove.tag');

        RuleTagOutcome::query()->create([
            'rule_id' => $rule->id,
            'tag_id' => $tag->id,
            'operation' => RuleTypes::TAG_OPERATION_REMOVE,
            'is_active' => true,
        ]);

        $userTag = UserTag::query()->create([
            'user_id' => $user->id,
            'tag_id' => $tag->id,
            'source_type' => RuleTypes::TAG_SOURCE_MANUAL,
            'source_id' => null,
            'assigned_at' => now()->subDay(),
        ]);

        $event = Event::query()->create([
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'user_id' => $user->id,
            'timestamp' => now(),
            'event_details' => ['source' => 'test'],
            'source' => 'tests',
        ]);

        app(RuleEngine::class)->processEvent($event);
        $execution = RuleExecution::query()->where('rule_id', $rule->id)->latest('id')->firstOrFail();

        $userTag->refresh();

        $this->assertNotNull($userTag->removed_at);
        $this->assertSame(RuleTypes::TAG_SOURCE_RULE, $userTag->removed_source_type);
        $this->assertSame($rule->id, $userTag->removed_source_id);
        $this->assertSame($execution->id, $userTag->removed_rule_execution_id);
    }

    public function test_remove_outcome_is_safe_noop_when_tag_missing(): void
    {
        $user = User::factory()->create(['role' => 'player']);
        $tag = Tag::query()->create([
            'code' => 'bonus_hunter',
            'name' => 'Bonus Hunter',
            'is_active' => true,
        ]);
        $rule = $this->createAlwaysMatchingRule('rule.remove.noop');

        RuleTagOutcome::query()->create([
            'rule_id' => $rule->id,
            'tag_id' => $tag->id,
            'operation' => RuleTypes::TAG_OPERATION_REMOVE,
            'is_active' => true,
        ]);

        $event = Event::query()->create([
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'user_id' => $user->id,
            'timestamp' => now(),
            'event_details' => ['source' => 'test'],
            'source' => 'tests',
        ]);

        app(RuleEngine::class)->processEvent($event);

        $this->assertDatabaseCount('user_tags', 0);
    }

    public function test_one_rule_can_have_multiple_tag_outcomes(): void
    {
        $user = User::factory()->create(['role' => 'player']);
        $tag1 = Tag::query()->create(['code' => 'live_casino_player', 'name' => 'Live Casino Player', 'is_active' => true]);
        $tag2 = Tag::query()->create(['code' => 'high_roller', 'name' => 'High Roller', 'is_active' => true]);
        $rule = $this->createAlwaysMatchingRule('rule.multiple.tags');

        RuleTagOutcome::query()->create([
            'rule_id' => $rule->id,
            'tag_id' => $tag1->id,
            'operation' => RuleTypes::TAG_OPERATION_ASSIGN,
            'is_active' => true,
        ]);

        RuleTagOutcome::query()->create([
            'rule_id' => $rule->id,
            'tag_id' => $tag2->id,
            'operation' => RuleTypes::TAG_OPERATION_ASSIGN,
            'is_active' => true,
        ]);

        $event = Event::query()->create([
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'user_id' => $user->id,
            'timestamp' => now(),
            'event_details' => ['source' => 'test'],
            'source' => 'tests',
        ]);

        app(RuleEngine::class)->processEvent($event);

        $this->assertSame(2, UserTag::query()
            ->where('user_id', $user->id)
            ->whereNull('removed_at')
            ->count());
    }

    public function test_inactive_outcome_is_not_executed(): void
    {
        $user = User::factory()->create(['role' => 'player']);
        $tag = Tag::query()->create(['code' => 'high_roller', 'name' => 'High Roller', 'is_active' => true]);
        $rule = $this->createAlwaysMatchingRule('rule.outcome.inactive');

        RuleTagOutcome::query()->create([
            'rule_id' => $rule->id,
            'tag_id' => $tag->id,
            'operation' => RuleTypes::TAG_OPERATION_ASSIGN,
            'is_active' => false,
        ]);

        $event = Event::query()->create([
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'user_id' => $user->id,
            'timestamp' => now(),
            'event_details' => ['source' => 'test'],
            'source' => 'tests',
        ]);

        app(RuleEngine::class)->processEvent($event);

        $this->assertSame(0, UserTag::query()->count());
    }

    public function test_assign_and_remove_keep_rule_execution_audit_links(): void
    {
        $user = User::factory()->create(['role' => 'player']);
        $tag = Tag::query()->create(['code' => 'inactive_14d', 'name' => 'Inactive 14d', 'is_active' => true]);

        $assignRule = $this->createAlwaysMatchingRule('rule.audit.assign');
        $removeRule = $this->createAlwaysMatchingRule(
            code: 'rule.audit.remove',
            eventType: EventType::TRANSACTION_DEPOSIT_INITIATED,
        );

        RuleTagOutcome::query()->create([
            'rule_id' => $assignRule->id,
            'tag_id' => $tag->id,
            'operation' => RuleTypes::TAG_OPERATION_ASSIGN,
            'is_active' => true,
        ]);

        RuleTagOutcome::query()->create([
            'rule_id' => $removeRule->id,
            'tag_id' => $tag->id,
            'operation' => RuleTypes::TAG_OPERATION_REMOVE,
            'is_active' => true,
        ]);

        $eventAssign = Event::query()->create([
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'user_id' => $user->id,
            'timestamp' => now(),
            'event_details' => ['source' => 'assign'],
            'source' => 'tests',
        ]);

        app(RuleEngine::class)->processEvent($eventAssign);
        $assignExecution = RuleExecution::query()->where('rule_id', $assignRule->id)->latest('id')->firstOrFail();

        $userTag = UserTag::query()->where('user_id', $user->id)->where('tag_id', $tag->id)->whereNull('removed_at')->firstOrFail();
        $this->assertSame($assignExecution->id, $userTag->rule_execution_id);

        $eventRemove = Event::query()->create([
            'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
            'user_id' => $user->id,
            'timestamp' => now()->addSecond(),
            'event_details' => ['source' => 'remove'],
            'source' => 'tests',
        ]);

        app(RuleEngine::class)->processEvent($eventRemove);
        $removeExecution = RuleExecution::query()->where('rule_id', $removeRule->id)->latest('id')->firstOrFail();

        $userTag->refresh();

        $this->assertSame($removeExecution->id, $userTag->removed_rule_execution_id);
    }
}
