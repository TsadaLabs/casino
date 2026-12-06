<?php

namespace Database\Seeders;

use App\Models\Rule;
use App\Models\RuleTagOutcome;
use App\Models\Tag;
use App\Support\Rules\RuleTypes;
use Illuminate\Database\Seeder;

class RuleTagOutcomesDemoSeeder extends Seeder
{
    public function run(): void
    {
        $mappings = [
            [
                'rule_code' => 'three_deposits_in_24h',
                'tag_code' => 'high_activity',
                'operation' => RuleTypes::TAG_OPERATION_ASSIGN,
            ],
            [
                'rule_code' => 'no_deposit_for_14d',
                'tag_code' => 'inactive_14d',
                'operation' => RuleTypes::TAG_OPERATION_ASSIGN,
            ],
            [
                'rule_code' => 'first_deposit',
                'tag_code' => 'inactive_14d',
                'operation' => RuleTypes::TAG_OPERATION_REMOVE,
            ],
            [
                'rule_code' => 'total_deposit_over_threshold_7d',
                'tag_code' => 'vip_candidate',
                'operation' => RuleTypes::TAG_OPERATION_ASSIGN,
            ],
        ];

        foreach ($mappings as $mapping) {
            $rule = Rule::query()->where('code', $mapping['rule_code'])->first();
            $tag = Tag::query()->where('code', $mapping['tag_code'])->first();

            if ($rule === null || $tag === null) {
                continue;
            }

            RuleTagOutcome::query()->updateOrCreate(
                [
                    'rule_id' => $rule->id,
                    'tag_id' => $tag->id,
                    'operation' => $mapping['operation'],
                ],
                [
                    'is_active' => true,
                ],
            );
        }
    }
}
