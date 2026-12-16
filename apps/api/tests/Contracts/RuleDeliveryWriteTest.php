<?php

namespace Tests\Contracts;

use App\Events\AdminEventRecorded;
use App\Jobs\ProcessRecordedEventJob;
use App\Models\Event;
use App\Models\Rule;
use App\Models\RuleExecution;
use App\Models\RuleTagOutcome;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserTag;
use App\Support\Events\EventRecorder;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as Events;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

class RuleDeliveryWriteTest extends WriteContractCase
{
    private function drain(): void
    {
        $job = Queue::connection('database')->pop('rules');
        $this->assertNotNull($job);
        $this->assertSame(ProcessRecordedEventJob::class, $job->resolveName());
        $job->fire();
        $this->assertDatabaseCount('jobs', 0);
    }

    private function snapshot(string $step): void
    {
        $executions = RuleExecution::orderBy('id')->get()->map(fn ($row) => [
            $row->only('id', 'rule_id', 'user_id', 'event_id', 'dedupe_key', 'status', 'context_json', 'error_message'),
            $row->matched_at !== null,
        ])->all();
        $tags = UserTag::orderBy('id')->get()->map(fn ($row) => [
            $row->except('created_at', 'updated_at', 'assigned_at', 'removed_at'), $row->assigned_at !== null, $row->removed_at !== null,
        ])->all();
        $this->recordResults('delivery-'.$step, compact('executions', 'tags'));
    }

    public function test_committed_event_delivery_replay_cooldown_and_tag_removal(): void
    {
        config(['queue.default' => 'database', 'queue.connections.database.connection' => 'pgsql',
            'rules.enabled' => true, 'rules.async_processing' => true, 'rules.debug_log_skipped' => false, 'rules.queue' => 'rules']);
        Events::fake([AdminEventRecorded::class]);
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $token = $admin->createToken('fixture')->plainTextToken;
        $player = User::factory()->create(['role' => 'player']);
        $tag = Tag::create(['code' => 'fixture', 'name' => 'Fixture', 'is_active' => true]);
        $node = fn ($type, $params) => ['id' => $type, 'type' => $type, 'params' => $params, 'enabled' => true, 'negate' => false];
        $field = $node('event_field', ['field' => 'event_details.channel', 'operator' => 'in', 'value' => ['browser', 'app']]);
        $period = ['period' => ['value' => 1, 'unit' => 'days']];
        $group = $node('group', ['operator' => 'AND', 'conditions' => [
            $field, $node('aggregate_count', ['event_type' => 'fixture.start', 'value' => 1, 'operator' => '>='] + $period),
            $node('aggregate_sum', ['event_type' => 'fixture.start', 'value_path' => 'points', 'value' => 5, 'operator' => '>='] + $period),
            $node('unique_user_event', ['event_type' => 'fixture.start', 'max_occurrences' => 3] + $period),
            $node('inactivity', ['event_type' => 'fixture.blocked'] + $period),
            ['enabled' => false] + $field, ['negate' => true] + $node('event_field', ['field' => 'source', 'operator' => 'equals', 'value' => 'excluded']),
        ]]);
        foreach (['start' => 'assign', 'stop' => 'remove'] as $event => $op) {
            $rule = Rule::create(['code' => 'fixture.'.$event, 'name' => $event, 'entity_type' => 'user', 'trigger_type' => 'event',
                'event_type' => 'fixture.'.$event, 'priority' => 1, 'cooldown_seconds' => $event === 'start' ? 3600 : 0,
                'conditions_json' => $event === 'start' ? $group : $field, 'is_active' => true]);
            RuleTagOutcome::create(['rule_id' => $rule->id, 'tag_id' => $tag->id, 'operation' => $op, 'is_active' => true]);
        }
        if (getenv('WRITE_TEST_TARGET') === 'go') {
            // Laravel consumes its own queue envelope. Only a committed ID crosses the boundary.
            $this->app->bindMethod([ProcessRecordedEventJob::class, 'handle'], function ($job) use ($token): void {
                $id = (new \ReflectionProperty($job, 'eventId'))->getValue($job);
                $response = Http::acceptJson()->withoutRedirecting()->timeout(6)->withToken($token)
                    ->post('http://write-pilot:8091/contracts/recorded-events/'.$id);
                $this->assertSame(204, $response->status());
            });
        }
        $context = ['user_id' => $player->id, 'source' => 'fixture', 'event_details' => ['channel' => 'app', 'points' => 5]];
        DB::beginTransaction();
        app(EventRecorder::class)->record('fixture.start', $context);
        $this->assertDatabaseCount('jobs', 0);
        DB::rollBack();
        $this->assertDatabaseCount('events', 0);
        $this->assertDatabaseCount('jobs', 0);

        foreach (['start', 'start', 'stop', 'stop'] as $i => $name) {
            DB::transaction(function () use ($name, $context): void {
                app(EventRecorder::class)->record('fixture.'.$name, $context);
                $this->assertDatabaseCount('jobs', 0);
            });
            $this->assertDatabaseCount('jobs', 1);
            $this->drain();
            $this->snapshot('event-'.$i);
            ProcessRecordedEventJob::dispatch(Event::max('id'))->onQueue('rules');
            $this->drain();
            $this->snapshot('replay-'.$i);
        }
        $this->assertSame(3, RuleExecution::count());
        $this->assertSame(1, UserTag::count());
        $this->assertSame(0, UserTag::whereNull('removed_at')->count());
        $this->assertSame('rule', UserTag::first()->removed_source_type);
        ProcessRecordedEventJob::dispatch(999999)->onQueue('rules');
        $this->drain();
        $this->snapshot('missing');

        if (getenv('WRITE_TEST_TARGET') === 'go') {
            $this->verifyGoRetry($token, $player, $context, $tag, $field);
        }
    }

    private function verifyGoRetry(string $token, User $player, array $context, Tag $tag, array $field): void
    {
        $attributes = ['entity_type' => 'user', 'trigger_type' => 'event', 'event_type' => 'fixture.retry',
            'cooldown_seconds' => 0, 'conditions_json' => $field, 'is_active' => true];
        $first = Rule::create(['code' => 'retry', 'name' => 'Retry', 'priority' => 1] + $attributes);
        RuleTagOutcome::create(['rule_id' => $first->id, 'tag_id' => $tag->id, 'operation' => 'assign', 'is_active' => true]);
        $blocked = Rule::create(['code' => 'blocked', 'name' => 'Blocked', 'priority' => 2,
            'outcome_type' => 'create_bonus_candidate'] + $attributes);
        app(EventRecorder::class)->record('fixture.retry', $context);
        $event = Event::max('id');
        $url = 'http://write-pilot:8091/contracts/recorded-events/'.$event;

        $this->assertSame(401, Http::acceptJson()->withoutRedirecting()->post($url)->status());
        $this->assertSame(403, Http::acceptJson()->withoutRedirecting()->withToken($player->createToken('fixture')->plainTextToken)->post($url)->status());
        // The second rule rejects delivery after the first has written a tag.
        $this->assertSame(409, Http::acceptJson()->withoutRedirecting()->withToken($token)->post($url)->status());
        $this->assertSame(0, RuleExecution::where('event_id', $event)->count());
        $this->assertSame(1, UserTag::count());
        $this->assertDatabaseCount('jobs', 1);

        $blocked->update(['is_active' => false]);
        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn () => $pool->acceptJson()->timeout(8)->withoutRedirecting()->withToken($token)->post($url),
            range(1, 4)
        ));
        foreach ($responses as $response) {
            $this->assertSame(204, $response->status());
        }
        // The original queued job can still be acknowledged after concurrent redelivery.
        $this->drain();
        $execution = RuleExecution::where('event_id', $event)->sole();
        $this->assertSame($first->id, $execution->rule_id);
        $assignment = UserTag::whereNull('removed_at')->sole();
        $this->assertSame($execution->id, $assignment->rule_execution_id);
        $this->assertSame(2, UserTag::count());
    }
}
