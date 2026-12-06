<?php

namespace App\Support\Rules;

final class ConditionSchema
{
    public const TYPE_GROUP = 'group';
    public const TYPE_EVENT_FIELD = 'event_field';
    public const TYPE_AGGREGATE_COUNT = 'aggregate_count';
    public const TYPE_AGGREGATE_SUM = 'aggregate_sum';
    public const TYPE_UNIQUE_USER_EVENT = 'unique_user_event';
    public const TYPE_INACTIVITY = 'inactivity';

    /** @var list<string> */
    public const SUPPORTED_TYPES = [
        self::TYPE_GROUP,
        self::TYPE_EVENT_FIELD,
        self::TYPE_AGGREGATE_COUNT,
        self::TYPE_AGGREGATE_SUM,
        self::TYPE_UNIQUE_USER_EVENT,
        self::TYPE_INACTIVITY,
    ];

    /** @var list<string> */
    public const GROUP_OPERATORS = ['AND', 'OR'];

    /** @var list<string> */
    public const EVENT_FIELD_OPERATORS = [
        'equals', 'not_equals', 'eq', '==', 'neq', '!=',
        'gt', '>', 'gte', '>=', 'lt', '<', 'lte', '<=',
        'contains', 'in',
    ];

    /** @var list<string> */
    public const COMPARISON_OPERATORS = ['>=', '>', '<', '<=', '==', '!='];

    /** @var list<string> */
    public const PERIOD_UNITS = ['seconds', 'hours', 'days'];
}
