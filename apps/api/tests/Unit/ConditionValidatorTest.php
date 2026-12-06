<?php

namespace Tests\Unit;

use App\Support\Rules\ConditionValidationException;
use App\Support\Rules\ConditionValidator;
use Tests\TestCase;

class ConditionValidatorTest extends TestCase
{
    public function test_accepts_valid_event_field_condition_schema(): void
    {
        $payload = [
            'id' => 'cond.root',
            'type' => 'event_field',
            'enabled' => true,
            'negate' => false,
            'params' => [
                'field' => 'event_type',
                'operator' => 'equals',
                'value' => 'auth.player.login',
            ],
        ];

        app(ConditionValidator::class)->validate($payload);

        $this->assertTrue(true);
    }

    public function test_rejects_condition_without_required_base_fields(): void
    {
        $this->expectException(ConditionValidationException::class);

        app(ConditionValidator::class)->validate([
            'type' => 'event_field',
            'enabled' => true,
            'negate' => false,
            'params' => [
                'field' => 'event_type',
                'operator' => 'equals',
                'value' => 'auth.player.login',
            ],
        ]);
    }

    public function test_rejects_legacy_condition_payload(): void
    {
        $this->expectException(ConditionValidationException::class);

        app(ConditionValidator::class)->validate([
            'type' => 'event_field',
            'field' => 'event_type',
            'operator' => 'equals',
            'value' => 'auth.player.login',
        ]);
    }

    public function test_validates_group_with_nested_conditions(): void
    {
        $payload = [
            'id' => 'cond.group.root',
            'type' => 'group',
            'enabled' => true,
            'negate' => false,
            'params' => [
                'operator' => 'AND',
                'conditions' => [
                    [
                        'id' => 'cond.event.1',
                        'type' => 'event_field',
                        'enabled' => true,
                        'negate' => false,
                        'params' => [
                            'field' => 'event_type',
                            'operator' => 'equals',
                            'value' => 'transaction.deposit_initiated',
                        ],
                    ],
                    [
                        'id' => 'cond.unique.2',
                        'type' => 'unique_user_event',
                        'enabled' => true,
                        'negate' => false,
                        'params' => [
                            'event_type' => 'transaction.deposit_initiated',
                            'period' => [
                                'value' => 36500,
                                'unit' => 'days',
                            ],
                            'max_occurrences' => 1,
                        ],
                    ],
                ],
            ],
        ];

        app(ConditionValidator::class)->validate($payload);

        $this->assertTrue(true);
    }
}
