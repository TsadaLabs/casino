<?php

namespace Tests\Feature;

use Illuminate\Contracts\Broadcasting\Factory as BroadcastFactory;
use App\Models\Event;
use App\Models\Rule;
use App\Models\RuleExecution;
use App\Models\User;
use App\Support\Events\EventRecorder;
use App\Support\Events\EventType;
use App\Support\Rules\RuleEngine;
use App\Support\Rules\RuleTypes;
use Mockery;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class RuleEngineTest extends TestCase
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
    private function aggregateCountCondition(
        string $eventType,
        string $operator,
        int $value,
        int $periodValue,
        string $periodUnit,
        string $id = 'cond.aggregate_count.default',
    ): array {
        return [
            'id' => $id,
            'type' => 'aggregate_count',
            'enabled' => true,
            'negate' => false,
            'params' => [
                'event_type' => $eventType,
                'operator' => $operator,
                'value' => $value,
                'period' => [
                    'value' => $periodValue,
                    'unit' => $periodUnit,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function aggregateSumCondition(
        string $eventType,
        string $valuePath,
        string $operator,
        int $value,
        int $periodValue,
        string $periodUnit,
        string $id = 'cond.aggregate_sum.default',
    ): array {
        return [
            'id' => $id,
            'type' => 'aggregate_sum',
            'enabled' => true,
            'negate' => false,
            'params' => [
                'event_type' => $eventType,
                'value_path' => $valuePath,
                'operator' => $operator,
                'value' => $value,
                'period' => [
                    'value' => $periodValue,
                    'unit' => $periodUnit,
                ],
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
        config(['rules.debug_log_skipped' => true]);
        config(['rules.async_processing' => false]);
    }

    public function test_rule_matches_for_expected_event_type(): void
    {
        $user = User::factory()->create(['role' => 'player']);

        $rule = Rule::query()->create([
            'name' => 'First Deposit',
            'code' => 'test.first_deposit',
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
            'conditions_json' => $this->eventFieldCondition(EventType::TRANSACTION_DEPOSIT_INITIATED, 'cond.event_field.first_deposit'),
            'is_active' => true,
            'priority' => 1,
            'cooldown_seconds' => 0,
        ]);

        $event = Event::query()->create([
            'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
            'user_id' => $user->id,
            'timestamp' => now(),
            'event_details' => ['amount_minor' => 10000],
            'source' => 'test',
        ]);

        $result = app(RuleEngine::class)->processEvent($event);

        $this->assertSame(1, $result['matched_count']);
        $this->assertDatabaseHas('rule_executions', [
            'rule_id' => $rule->id,
            'event_id' => $event->id,
            'status' => RuleTypes::STATUS_MATCHED,
        ]);
    }

    public function test_rule_does_not_match_different_event_type(): void
    {
        $user = User::factory()->create(['role' => 'player']);

        Rule::query()->create([
            'name' => 'Deposit Rule',
            'code' => 'test.deposit_only',
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
            'conditions_json' => $this->eventFieldCondition(EventType::TRANSACTION_DEPOSIT_INITIATED, 'cond.event_field.deposit_only'),
            'is_active' => true,
            'priority' => 1,
            'cooldown_seconds' => 0,
        ]);

        $event = Event::query()->create([
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'user_id' => $user->id,
            'timestamp' => now(),
            'event_details' => [],
            'source' => 'test',
        ]);

        $result = app(RuleEngine::class)->processEvent($event);

        $this->assertSame(0, $result['matched_count']);
        $this->assertDatabaseCount('rule_executions', 0);
    }

    public function test_rule_validates_aggregate_sum_threshold(): void
    {
        $user = User::factory()->create(['role' => 'player']);

        Rule::query()->create([
            'name' => 'Deposit Sum Rule',
            'code' => 'test.deposit_sum_7d',
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
            'conditions_json' => $this->aggregateSumCondition(
                EventType::TRANSACTION_DEPOSIT_INITIATED,
                'amount_minor',
                '>=',
                100000,
                7,
                'days',
                'cond.aggregate_sum.deposit_sum_7d'
            ),
            'is_active' => true,
            'priority' => 1,
            'cooldown_seconds' => 0,
        ]);

        Event::query()->create([
            'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
            'user_id' => $user->id,
            'timestamp' => now()->subDays(3),
            'event_details' => ['amount_minor' => 50000],
            'source' => 'test',
        ]);

        $event = Event::query()->create([
            'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
            'user_id' => $user->id,
            'timestamp' => now(),
            'event_details' => ['amount_minor' => 50000],
            'source' => 'test',
        ]);

        $result = app(RuleEngine::class)->processEvent($event);

        $this->assertSame(1, $result['matched_count']);
    }

    public function test_rule_validates_aggregate_count_threshold(): void
    {
        $user = User::factory()->create(['role' => 'player']);

        Rule::query()->create([
            'name' => 'Deposit Count Rule',
            'code' => 'test.deposit_count_24h',
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
            'conditions_json' => $this->aggregateCountCondition(
                EventType::TRANSACTION_DEPOSIT_INITIATED,
                '>=',
                3,
                24,
                'hours',
                'cond.aggregate_count.deposit_count_24h'
            ),
            'is_active' => true,
            'priority' => 1,
            'cooldown_seconds' => 0,
        ]);

        Event::query()->create([
            'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
            'user_id' => $user->id,
            'timestamp' => now()->subHours(6),
            'event_details' => ['amount_minor' => 1000],
            'source' => 'test',
        ]);

        Event::query()->create([
            'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
            'user_id' => $user->id,
            'timestamp' => now()->subHours(3),
            'event_details' => ['amount_minor' => 1000],
            'source' => 'test',
        ]);

        $event = Event::query()->create([
            'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
            'user_id' => $user->id,
            'timestamp' => now(),
            'event_details' => ['amount_minor' => 1000],
            'source' => 'test',
        ]);

        $result = app(RuleEngine::class)->processEvent($event);

        $this->assertSame(1, $result['matched_count']);
    }

    public function test_group_and_and_or_operators_work(): void
    {
        $user = User::factory()->create(['role' => 'player']);

        Rule::query()->create([
            'name' => 'AND Rule',
            'code' => 'test.and_rule',
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
            'conditions_json' => $this->groupCondition(
                'AND',
                [
                    $this->eventFieldCondition(EventType::TRANSACTION_DEPOSIT_INITIATED, 'cond.event_field.and_rule'),
                    $this->aggregateCountCondition(
                        EventType::TRANSACTION_DEPOSIT_INITIATED,
                        '>=',
                        1,
                        1,
                        'days',
                        'cond.aggregate_count.and_rule'
                    ),
                ],
                'cond.group.and_rule'
            ),
            'is_active' => true,
            'priority' => 1,
            'cooldown_seconds' => 0,
        ]);

        Rule::query()->create([
            'name' => 'OR Rule',
            'code' => 'test.or_rule',
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
            'conditions_json' => $this->groupCondition(
                'OR',
                [
                    $this->eventFieldCondition(EventType::AUTH_PLAYER_LOGIN, 'cond.event_field.or_rule.login'),
                    $this->eventFieldCondition(EventType::TRANSACTION_DEPOSIT_INITIATED, 'cond.event_field.or_rule.deposit'),
                ],
                'cond.group.or_rule'
            ),
            'is_active' => true,
            'priority' => 2,
            'cooldown_seconds' => 0,
        ]);

        $event = Event::query()->create([
            'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
            'user_id' => $user->id,
            'timestamp' => now(),
            'event_details' => ['amount_minor' => 1000],
            'source' => 'test',
        ]);

        $result = app(RuleEngine::class)->processEvent($event);

        $this->assertSame(2, $result['matched_count']);
    }

    public function test_inactive_rule_is_not_executed(): void
    {
        $user = User::factory()->create(['role' => 'player']);

        Rule::query()->create([
            'name' => 'Inactive Rule',
            'code' => 'test.inactive_rule',
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'conditions_json' => $this->eventFieldCondition(EventType::AUTH_PLAYER_LOGIN, 'cond.event_field.inactive_rule'),
            'is_active' => false,
            'priority' => 1,
            'cooldown_seconds' => 0,
        ]);

        $event = Event::query()->create([
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'user_id' => $user->id,
            'timestamp' => now(),
            'event_details' => [],
            'source' => 'test',
        ]);

        $result = app(RuleEngine::class)->processEvent($event);

        $this->assertSame(0, $result['processed']);
        $this->assertDatabaseCount('rule_executions', 0);
    }

    public function test_duplicate_execution_is_not_created_twice_for_same_event(): void
    {
        $user = User::factory()->create(['role' => 'player']);

        Rule::query()->create([
            'name' => 'Duplicate Rule',
            'code' => 'test.duplicate_rule',
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'conditions_json' => $this->eventFieldCondition(EventType::AUTH_PLAYER_LOGIN, 'cond.event_field.duplicate_rule'),
            'is_active' => true,
            'priority' => 1,
            'cooldown_seconds' => 0,
        ]);

        $event = Event::query()->create([
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'user_id' => $user->id,
            'timestamp' => now(),
            'event_details' => [],
            'source' => 'test',
        ]);

        app(RuleEngine::class)->processEvent($event);
        app(RuleEngine::class)->processEvent($event);

        $this->assertSame(1, RuleExecution::query()->count());
    }

    public function test_cooldown_prevents_rapid_retriggering(): void
    {
        $user = User::factory()->create(['role' => 'player']);

        $rule = Rule::query()->create([
            'name' => 'Cooldown Rule',
            'code' => 'test.cooldown_rule',
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'conditions_json' => $this->eventFieldCondition(EventType::AUTH_PLAYER_LOGIN, 'cond.event_field.cooldown_rule'),
            'is_active' => true,
            'priority' => 1,
            'cooldown_seconds' => 3600,
        ]);

        RuleExecution::query()->create([
            'rule_id' => $rule->id,
            'user_id' => $user->id,
            'event_id' => null,
            'status' => RuleTypes::STATUS_MATCHED,
            'matched_at' => now()->subMinutes(5),
            'context_json' => ['seed' => true],
            'dedupe_key' => 'seed:cooldown:'.$rule->id.':'.$user->id,
        ]);

        $event = Event::query()->create([
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'user_id' => $user->id,
            'timestamp' => now(),
            'event_details' => [],
            'source' => 'test',
        ]);

        $result = app(RuleEngine::class)->processEvent($event);

        $this->assertSame(0, $result['matched_count']);
    }

    public function test_event_recorder_triggers_rule_engine_pipeline(): void
    {
        $user = User::factory()->create(['role' => 'player']);

        Rule::query()->create([
            'name' => 'Recorder Integration Rule',
            'code' => 'test.recorder_integration',
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'conditions_json' => $this->eventFieldCondition(EventType::AUTH_PLAYER_LOGIN, 'cond.event_field.recorder_integration'),
            'is_active' => true,
            'priority' => 1,
            'cooldown_seconds' => 0,
        ]);

        app(EventRecorder::class)->record(EventType::AUTH_PLAYER_LOGIN, [
            'user_id' => $user->id,
            'source' => 'test',
            'event_details' => ['status' => 'success'],
        ]);

        $this->assertDatabaseHas('rule_executions', [
            'user_id' => $user->id,
            'status' => RuleTypes::STATUS_MATCHED,
        ]);
    }

    public function test_event_recorder_still_triggers_rule_engine_when_broadcast_fails(): void
    {
        $user = User::factory()->create(['role' => 'player']);

        Rule::query()->create([
            'name' => 'Recorder Broadcast Failure Rule',
            'code' => 'test.recorder_broadcast_failure',
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'conditions_json' => $this->eventFieldCondition(EventType::AUTH_PLAYER_LOGIN, 'cond.event_field.recorder_broadcast_failure'),
            'is_active' => true,
            'priority' => 1,
            'cooldown_seconds' => 0,
        ]);

        $broadcastFactory = Mockery::mock(BroadcastFactory::class);
        $broadcastFactory->shouldReceive('event')
            ->once()
            ->andThrow(new \RuntimeException('broadcast unavailable'));

        $this->app->instance(BroadcastFactory::class, $broadcastFactory);

        app(EventRecorder::class)->record(EventType::AUTH_PLAYER_LOGIN, [
            'user_id' => $user->id,
            'source' => 'test',
            'event_details' => ['status' => 'success'],
        ]);

        $this->assertDatabaseHas('events', [
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'user_id' => $user->id,
        ]);

        $this->assertDatabaseHas('rule_executions', [
            'user_id' => $user->id,
            'status' => RuleTypes::STATUS_MATCHED,
        ]);
    }
}
