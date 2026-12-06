<?php

namespace App\Support\Rules;

final class RuleTypes
{
    public const ENTITY_USER = 'user';

    public const TRIGGER_EVENT = 'event';
    public const TRIGGER_SCHEDULED = 'scheduled';
    public const TRIGGER_MANUAL = 'manual';

    public const STATUS_MATCHED = 'matched';
    public const STATUS_SKIPPED = 'skipped';
    public const STATUS_FAILED = 'failed';

    public const TAG_OPERATION_ASSIGN = 'assign';
    public const TAG_OPERATION_REMOVE = 'remove';

    public const TAG_SOURCE_RULE = 'rule';
    public const TAG_SOURCE_MANUAL = 'manual';
    public const TAG_SOURCE_SYSTEM = 'system';

    public const OUTCOME_ASSIGN_TAG = 'assign_tag';
    public const OUTCOME_REMOVE_TAG = 'remove_tag';
    public const OUTCOME_TRIGGER_ACTION = 'trigger_action';
    public const OUTCOME_ADD_USER_TO_SEGMENT = 'add_user_to_segment';
    public const OUTCOME_CREATE_BONUS_CANDIDATE = 'create_bonus_candidate';
}
