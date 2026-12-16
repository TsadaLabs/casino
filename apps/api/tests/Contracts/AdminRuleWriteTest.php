<?php

namespace Tests\Contracts;

use App\Models\Rule;
use App\Models\RuleExecution;
use App\Models\User;

class AdminRuleWriteTest extends AdminReferenceWriteCase
{
    protected const RESOURCE = 'rules';

    protected function relatedState(): array
    {
        return [
            'deleted' => Rule::onlyTrashed()->orderBy('id')->pluck('id')->all(),
            'history' => RuleExecution::orderBy('id')->get(['rule_id', 'status', 'dedupe_key'])->toArray(),
        ];
    }

    public function test_rule_mutations_validate_nested_conditions_and_keep_execution_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $player = User::factory()->create(['role' => 'player']);
        $node = fn ($type, $params) => ['id' => 'fixture.'.$type, 'type' => $type, 'enabled' => true, 'negate' => false, 'params' => $params];
        $field = $node('event_field', ['field' => 'source', 'operator' => 'equals', 'value' => 'fixture']);
        $input = ['code' => 'fixture.rule_1', 'name' => 'Rule', 'entity_type' => 'user', 'trigger_type' => 'event',
            'conditions_json' => $field];
        $this->mutate($player->createToken('fixture')->plainTextToken, 'POST', null, $input, 403);
        $this->mutate($admin, 'POST', null, ['code' => 'BAD'] + $input, 422);
        $this->mutate($admin, 'POST', null, ['priority' => -1] + $input, 422);
        $this->mutate($admin, 'POST', null, ['cooldown_seconds' => 31536001] + $input, 422);
        $period = ['period' => ['value' => 1, 'unit' => 'days']];
        $comparison = ['operator' => '>=', 'value' => 1] + $period;
        foreach ([
            $node('unknown', []), $node('group', ['operator' => 'AND', 'conditions' => []]),
            $node('event_field', ['field' => 'source', 'operator' => 'equals']),
            $node('aggregate_sum', $comparison), $node('aggregate_count', ['operator' => 'equals'] + $comparison),
            $node('inactivity', ['period' => ['value' => 2, 'unit' => 'weeks']]),
            $node('unique_user_event', ['event_type' => 'fixture', 'max_occurrences' => 'abc'] + $period),
            ['enabled' => 1] + $field,
        ] as $invalid) {
            $group = $node('group', ['operator' => 'OR', 'conditions' => [$field, $invalid]]);
            $this->mutate($admin, 'POST', null, ['conditions_json' => $group] + $input, 422);
        }
        $group = $node('group', ['operator' => 'AND', 'conditions' => [
            $field, $node('aggregate_count', $comparison), $node('aggregate_sum', ['value_path' => 'points'] + $comparison),
            $node('unique_user_event', ['event_type' => 'fixture', 'max_occurrences' => 1] + $period),
            $node('inactivity', ['event_type' => 'other'] + $period),
        ]]);
        $created = $this->mutate($admin, 'POST', null, ['conditions_json' => $group, 'priority' => 7, 'is_active' => false,
            'outcome_type' => 'assign_tag', 'outcome_payload_json' => ['tag_id' => 7]] + $input, 201);
        $id = $created['id'];
        $this->mutate($admin, 'POST', null, $input, 422);
        $updated = $this->mutate($admin, 'PUT', $id, $input, 200);
        $this->assertSame(100, $updated['priority']);
        $this->assertTrue($updated['is_active']);
        $this->assertNull($updated['outcome_payload_json']);
        RuleExecution::create(['rule_id' => $id, 'user_id' => $player->id, 'status' => 'matched', 'matched_at' => now(), 'dedupe_key' => 'fixture-history']);
        $this->mutate($admin, 'DELETE', $id, [], 200);
        $this->mutate($admin, 'POST', null, $input, 422);
        $this->mutate($admin, 'PUT', $id, $input, 404);
        $this->mutate($admin, 'POST', $id, [], 200, '/restore');
        $this->mutate($admin, 'POST', $id, [], 200, '/restore');
        $this->assertSame(1, RuleExecution::count());
    }
}
