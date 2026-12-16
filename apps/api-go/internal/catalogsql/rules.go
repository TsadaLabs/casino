package catalogsql

const rowDates = `,to_char(x.created_at,` + isoFormat + `) AS created_at,to_char(x.updated_at,` + isoFormat + `) AS updated_at`

const TagSelect = `SELECT x.id,x.code,x.name,x.description,x.is_active,to_char(x.deleted_at,` + isoFormat + `) AS deleted_at` + rowDates + `
 FROM tags x WHERE x.deleted_at IS NULL`

const RuleSelect = `SELECT x.id,x.name,x.code,x.description,x.entity_type,x.trigger_type,x.event_type,
 x.conditions_json,x.is_active,x.priority,x.cooldown_seconds,x.outcome_type,x.outcome_payload_json` + rowDates + `
 FROM rules x WHERE x.deleted_at IS NULL`

const ruleInfo = `CASE WHEN r.id IS NOT NULL THEN json_build_object('id',r.id,'code',r.code,'name',r.name) END AS rule`
const userInfo = `CASE WHEN u.id IS NOT NULL THEN json_build_object('id',u.id,'email',u.email) END AS "user"`
const OutcomeSelect = `SELECT x.id,x.rule_id,x.tag_id,x.operation,x.is_active,` + ruleInfo + `,
 CASE WHEN t.id IS NOT NULL THEN json_build_object('id',t.id,'code',t.code,'name',t.name,'is_active',t.is_active) END AS tag` + rowDates + `
 FROM rule_tag_outcomes x LEFT JOIN tags t ON x.tag_id=t.id AND t.deleted_at IS NULL
 LEFT JOIN rules r ON r.id=x.rule_id AND r.deleted_at IS NULL WHERE true`

const ExecutionSelect = `SELECT x.id,x.rule_id,x.user_id,x.event_id,x.status,to_char(x.matched_at,` + isoFormat + `) AS matched_at,
 x.context_json,x.error_message,x.dedupe_key,` + ruleInfo + "," + userInfo + `,
 CASE WHEN e.id IS NOT NULL THEN json_build_object('id',e.id,'event_id',e.event_id,'event_type',e.event_type,
 'timestamp',to_char(e.timestamp,` + isoFormat + `)) END AS event` + rowDates + `
 FROM rule_executions x LEFT JOIN rules r ON r.id=x.rule_id AND r.deleted_at IS NULL
 LEFT JOIN users u ON u.id=x.user_id LEFT JOIN events e ON e.id=x.event_id WHERE true`

const assignment = `SELECT x.id,x.user_id,x.tag_id,x.source_type,x.source_id,x.rule_execution_id,
 to_char(x.assigned_at,` + isoFormat + `) AS assigned_at,to_char(x.removed_at,` + isoFormat + `) AS removed_at,
 x.removed_source_type,x.removed_source_id,x.removed_rule_execution_id,
 CASE WHEN t.id IS NOT NULL THEN json_build_object('id',t.id,'code',t.code,'name',t.name) END AS tag` + rowDates
const assignedExecution = `,(SELECT json_build_object('id',a.id,'rule_id',a.rule_id,'status',a.status,'matched_at',to_char(a.matched_at,` + isoFormat + `))
 FROM rule_executions a WHERE a.id=x.rule_execution_id) AS assigned_rule_execution`
const removedExecution = `,(SELECT json_build_object('id',a.id,'rule_id',a.rule_id,'status',a.status,'matched_at',to_char(a.matched_at,` + isoFormat + `))
 FROM rule_executions a WHERE a.id=x.removed_rule_execution_id) AS removed_rule_execution`
const userTagFrom = ` FROM user_tags x LEFT JOIN tags t ON t.id=x.tag_id AND t.deleted_at IS NULL`

// Laravel includes only the relations loaded by each action.
const AssignedTag = assignment + assignedExecution + userTagFrom
const RemovedTag = assignment + removedExecution + userTagFrom
const TagHistory = assignment + assignedExecution + removedExecution + "," + userInfo + userTagFrom + " LEFT JOIN users u ON u.id=x.user_id WHERE true"

const EventSelect = `SELECT x.id,x.event_id::text,x.event_type,x.user_id,u.email AS user_email,
 to_char(x.timestamp,` + isoFormat + `) AS timestamp,x.event_details,x.incident_id,x.error_code,x.provider_name,x.source` + rowDates + `
 FROM events x LEFT JOIN users u ON u.id=x.user_id WHERE true`
