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

## 3. Event delivery

The worker processes durable delivery records in a transaction. It locks matching rules by priority and ID. A successful match uses a deduplication key tied to the rule, user and event. Cooldown checks ignore unrelated users. An invalid definition produces a failed execution while the worker continues with the remaining rules. Missing or inactive tags produce individual failed operations. Database failures abort the transaction for retry.

See [delivery](../apps/api-go/internal/commands/delivery.go) and [condition validation](../apps/api-go/internal/rules/conditions.go).

## Analytics-only events

The [favorites events](save-game-plan.md#event-contract) are available in Events. They have no rule or broadcast deliveries and are excluded from rule history, including unfiltered activity and inactivity checks. The event type API marks them with `analytics_only: true` so the editor can omit them.
