<?php

namespace Tests\Feature;

use App\Jobs\ProcessRecordedEventJob;
use App\Models\Event;
use App\Models\Rule;
use App\Models\RuleExecution;
use App\Models\User;
use App\Support\Events\EventType;
use App\Support\Rules\RuleTypes;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class ProcessRecordedEventJobTest extends TestCase
{
    use RefreshAllDatabases;

    protected function setUp(): void
    {
        parent::setUp();

        config(['rules.enabled' => true]);
        config(['rules.debug_log_skipped' => true]);
        config(['rules.async_processing' => true]);
    }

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

    public function test_process_recorded_event_job_runs_rule_engine_pipeline(): void
    {
        $user = User::factory()->create(['role' => 'player']);

        $rule = Rule::query()->create([
            'name' => 'Async Recorder Rule',
            'code' => 'test.async_recorder_rule',
            'trigger_type' => RuleTypes::TRIGGER_EVENT,
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'conditions_json' => $this->eventFieldCondition(EventType::AUTH_PLAYER_LOGIN, 'cond.event_field.async_recorder_rule'),
            'is_active' => true,
            'priority' => 1,
            'cooldown_seconds' => 0,
        ]);

        $event = Event::query()->create([
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'user_id' => $user->id,
            'timestamp' => now(),
            'event_details' => ['status' => 'success'],
            'source' => 'test',
        ]);

        (new ProcessRecordedEventJob($event->id))->handle(app(\App\Support\Rules\RuleEngine::class));

        $this->assertDatabaseHas('rule_executions', [
            'rule_id' => $rule->id,
            'event_id' => $event->id,
            'user_id' => $user->id,
            'status' => RuleTypes::STATUS_MATCHED,
        ]);
    }

    public function test_process_recorded_event_job_skips_missing_event(): void
    {
        (new ProcessRecordedEventJob(999999))->handle(app(\App\Support\Rules\RuleEngine::class));

        $this->assertSame(0, RuleExecution::query()->count());
    }
}
