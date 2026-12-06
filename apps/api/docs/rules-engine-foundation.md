# Rules Engine Foundation (MVP)

## 1. Added Tables

- `rules`
  - Stores reusable automation rules.
  - Key fields: `code`, `trigger_type`, `event_type`, `conditions_json`, `is_active`, `priority`, `cooldown_seconds`, `outcome_type`, `outcome_payload_json`.
- `rule_executions`
  - Audit trail for rule processing per event/user.
  - Key fields: `rule_id`, `user_id`, `event_id`, `status`, `matched_at`, `context_json`, `error_message`, `dedupe_key`.

## 2. Condition JSON Format

Rules use a tree-like condition DSL.

Group node:

```json
{
  "type": "group",
  "operator": "AND",
  "conditions": [
    { "type": "event_field", "field": "event_type", "operator": "equals", "value": "transaction.deposit_initiated" },
    { "type": "aggregate_count", "event_type": "transaction.deposit_initiated", "period_hours": 24, "operator": ">=", "value": 3 }
  ]
}
```

Supported leaf types in MVP:

- `event_field`
- `aggregate_count`
- `aggregate_sum`
- `unique_user_event`
- `inactivity`

## 3. Engine Invocation

- The engine is invoked from `EventRecorder` right after an `events` row is created.
- Flow:
  1. event is persisted
  2. `RuleEngine::processEvent(event)` is called
  3. active matching rules are loaded (`trigger_type=event`, `event_type` match)
  4. conditions are evaluated
  5. `rule_executions` row is written with `matched|skipped|failed`

## 4. Current MVP Limitations

- Only event-triggered rules are executed now.
- Outcomes (`assign_tag`, `remove_tag`, `trigger_action`, etc.) are stored as metadata only and are not executed.
- Aggregation over event detail numeric values is done in application layer (not optimized for very large datasets yet).
- `skipped` rows are optional and controlled by config (`rules.debug_log_skipped`).

## 5. Next Steps

- Tags:
  - Add `tags`/`user_tags` tables.
  - Implement outcome executor for `assign_tag` / `remove_tag`.
- Actions:
  - Add action dispatcher interface and queue-backed executors.
  - Execute `trigger_action` outcomes from matched executions.
- Admin UI:
  - Add CRUD for `rules`.
  - Add read-only `rule_executions` list with filters and failure diagnostics.
  - Add dry-run endpoint for rule testing against sample event payloads.
