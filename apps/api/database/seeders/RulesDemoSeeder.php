<?php

namespace Database\Seeders;

use App\Models\Rule;
use App\Support\Events\EventType;
use App\Support\Rules\RuleTypes;
use Illuminate\Database\Seeder;

class RulesDemoSeeder extends Seeder
{
    public function run(): void
    {
        $rules = [
            [
                'name' => 'First Deposit',
                'code' => 'first_deposit',
                'description' => 'Matches when user makes their first deposit event.',
                'entity_type' => RuleTypes::ENTITY_USER,
                'trigger_type' => RuleTypes::TRIGGER_EVENT,
                'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
                'is_active' => true,
                'priority' => 10,
                'cooldown_seconds' => 0,
                'conditions_json' => [
                    'id' => 'cond.group.first_deposit',
                    'type' => 'group',
                    'enabled' => true,
                    'negate' => false,
                    'params' => [
                        'operator' => 'AND',
                        'conditions' => [
                            [
                                'id' => 'cond.event_field.first_deposit',
                                'type' => 'event_field',
                                'enabled' => true,
                                'negate' => false,
                                'params' => [
                                    'field' => 'event_type',
                                    'operator' => 'equals',
                                    'value' => EventType::TRANSACTION_DEPOSIT_INITIATED,
                                ],
                            ],
                            [
                                'id' => 'cond.unique_user_event.first_deposit',
                                'type' => 'unique_user_event',
                                'enabled' => true,
                                'negate' => false,
                                'params' => [
                                    'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
                                    'period' => [
                                        'value' => 36500,
                                        'unit' => 'days',
                                    ],
                                    'max_occurrences' => 1,
                                ],
                            ],
                        ],
                    ],
                ],
                'outcome_type' => RuleTypes::OUTCOME_ASSIGN_TAG,
                'outcome_payload_json' => ['tag' => 'vip_candidate'],
            ],
            [
                'name' => 'Three Deposits In 24h',
                'code' => 'three_deposits_in_24h',
                'description' => 'Matches when user reaches 3 deposit events in 24 hours.',
                'entity_type' => RuleTypes::ENTITY_USER,
                'trigger_type' => RuleTypes::TRIGGER_EVENT,
                'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
                'is_active' => true,
                'priority' => 20,
                'cooldown_seconds' => 3600,
                'conditions_json' => [
                    'id' => 'cond.aggregate_count.three_deposits_24h',
                    'type' => 'aggregate_count',
                    'enabled' => true,
                    'negate' => false,
                    'params' => [
                        'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
                        'period' => [
                            'value' => 24,
                            'unit' => 'hours',
                        ],
                        'operator' => '>=',
                        'value' => 3,
                    ],
                ],
                'outcome_type' => RuleTypes::OUTCOME_ASSIGN_TAG,
                'outcome_payload_json' => ['tag' => 'deposit_3_24h'],
            ],
            [
                'name' => 'Total Deposit Over Threshold 7d',
                'code' => 'total_deposit_over_threshold_7d',
                'description' => 'Matches when deposit amount sum in 7 days exceeds threshold.',
                'entity_type' => RuleTypes::ENTITY_USER,
                'trigger_type' => RuleTypes::TRIGGER_EVENT,
                'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
                'is_active' => true,
                'priority' => 30,
                'cooldown_seconds' => 3600,
                'conditions_json' => [
                    'id' => 'cond.aggregate_sum.total_deposit_7d',
                    'type' => 'aggregate_sum',
                    'enabled' => true,
                    'negate' => false,
                    'params' => [
                        'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
                        'value_path' => 'amount_minor',
                        'period' => [
                            'value' => 7,
                            'unit' => 'days',
                        ],
                        'operator' => '>=',
                        'value' => 100000,
                    ],
                ],
                'outcome_type' => RuleTypes::OUTCOME_CREATE_BONUS_CANDIDATE,
                'outcome_payload_json' => ['bonus_type' => 'deposit_weekly_threshold'],
            ],
            [
                'name' => 'First Bet',
                'code' => 'first_bet',
                'description' => 'Matches when user makes first processed bet event.',
                'entity_type' => RuleTypes::ENTITY_USER,
                'trigger_type' => RuleTypes::TRIGGER_EVENT,
                'event_type' => EventType::SLOTEGRATOR_BET_PROCESSED,
                'is_active' => true,
                'priority' => 40,
                'cooldown_seconds' => 0,
                'conditions_json' => [
                    'id' => 'cond.unique_user_event.first_bet',
                    'type' => 'unique_user_event',
                    'enabled' => true,
                    'negate' => false,
                    'params' => [
                        'event_type' => EventType::SLOTEGRATOR_BET_PROCESSED,
                        'period' => [
                            'value' => 36500,
                            'unit' => 'days',
                        ],
                        'max_occurrences' => 1,
                    ],
                ],
                'outcome_type' => RuleTypes::OUTCOME_ASSIGN_TAG,
                'outcome_payload_json' => ['tag' => 'bettor_first_time'],
            ],
            [
                'name' => 'No Deposit For 14d',
                'code' => 'no_deposit_for_14d',
                'description' => 'Matches when user has no deposits in the last 14 days.',
                'entity_type' => RuleTypes::ENTITY_USER,
                'trigger_type' => RuleTypes::TRIGGER_EVENT,
                'event_type' => EventType::AUTH_PLAYER_LOGIN,
                'is_active' => true,
                'priority' => 50,
                'cooldown_seconds' => 86400,
                'conditions_json' => [
                    'id' => 'cond.inactivity.no_deposit_14d',
                    'type' => 'inactivity',
                    'enabled' => true,
                    'negate' => false,
                    'params' => [
                        'event_type' => EventType::TRANSACTION_DEPOSIT_INITIATED,
                        'period' => [
                            'value' => 14,
                            'unit' => 'days',
                        ],
                    ],
                ],
                'outcome_type' => RuleTypes::OUTCOME_TRIGGER_ACTION,
                'outcome_payload_json' => ['action' => 'retention_nudge'],
            ],
        ];

        foreach ($rules as $rule) {
            Rule::query()->updateOrCreate(
                ['code' => $rule['code']],
                $rule,
            );
        }
    }
}
