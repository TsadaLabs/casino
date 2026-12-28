package commands

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"math/big"
	"strconv"
	"strings"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/rules"
)

type eventRule struct {
	ID        int64
	Condition string
	Cooldown  int64
	Outcome   string
	Bonus     string
}

func decodeRuleJSON(text string, dest any) error {
	decoder := json.NewDecoder(strings.NewReader(text))
	decoder.UseNumber()
	return decoder.Decode(dest)
}

func deliver(ctx context.Context, tx pgx.Tx, id int64) error {
	var event rules.Event
	var raw string
	err := tx.QueryRow(ctx, `SELECT user_id,json_build_object('event_type',event_type,'source',source,
 'provider_name',provider_name,'error_code',error_code,'event_details',event_details)::text
 FROM events WHERE id=$1 FOR SHARE`, id).Scan(&event.UserID, &raw)
	if errors.Is(err, pgx.ErrNoRows) {
		return nil
	}
	if err != nil {
		return err
	}
	if err = decodeRuleJSON(raw, &event.Fields); err != nil {
		return err
	}
	if kind, _ := event.Fields["event_type"].(string); rules.AnalyticsOnly(kind) {
		return nil
	}
	// Lock in stable order before inspecting cooldown and dedupe state.
	rows, err := tx.Query(ctx, `SELECT id,conditions_json::text,cooldown_seconds,coalesce(outcome_type,''),coalesce(outcome_payload_json->>'bonus_id','')
 FROM rules WHERE deleted_at IS NULL AND is_active AND trigger_type='event'
 AND (event_type IS NULL OR event_type=$1) ORDER BY priority,id FOR UPDATE`, event.Fields["event_type"])
	if err != nil {
		return err
	}
	candidates, err := pgx.CollectRows(rows, pgx.RowToStructByPos[eventRule])
	if err != nil {
		return err
	}
	for _, candidate := range candidates {
		// Isolate permanent business rejections from other rules. A database
		// failure still aborts the delivery, including all earlier outcomes.
		err = pgx.BeginFunc(ctx, tx, func(ruleTx pgx.Tx) error { return executeRule(ctx, ruleTx, id, event, candidate) })
		if err == nil {
			continue
		}
		var rejection *catalogError
		if !errors.As(err, &rejection) || rejection.status < 400 || rejection.status >= 500 {
			return err
		}
		_, err = tx.Exec(ctx, `INSERT INTO rule_executions(rule_id,user_id,event_id,status,dedupe_key,error_message,created_at,updated_at)
 VALUES ($1,$2,$3,'failed',$4,$5,now(),now()) ON CONFLICT(dedupe_key) DO NOTHING`, candidate.ID, event.UserID, id, ruleKey(candidate.ID, event.UserID, id), rejection.body["message"])
		if err != nil {
			return err
		}
	}
	return nil
}

func ruleKey(rule int64, user *int64, event int64) string {
	actor := "null"
	if user != nil {
		actor = strconv.FormatInt(*user, 10)
	}
	return fmt.Sprintf("rule:%d:user:%s:event:%d", rule, actor, event)
}
func executeRule(ctx context.Context, tx pgx.Tx, eventID int64, event rules.Event, rule eventRule) error {
	key := ruleKey(rule.ID, event.UserID, eventID)
	var skip bool
	err := tx.QueryRow(ctx, `SELECT EXISTS(SELECT 1 FROM rule_executions
 WHERE rule_id=$1 AND status='matched' AND (dedupe_key=$2 OR
 ($3::bigint>0 AND ($4::bigint IS NULL OR user_id=$4) AND matched_at>now()-$3*interval '1 second')))`,
		rule.ID, key, rule.Cooldown, event.UserID).Scan(&skip)
	if err != nil || skip {
		return err
	}
	var node map[string]any
	if err = decodeRuleJSON(rule.Condition, &node); err != nil || rules.Validate(node) != nil {
		return badCommand(422, "Invalid rule condition")
	}
	matched, err := rules.Evaluate(node, event, func(kind string, seconds int64, path string) (*big.Rat, error) {
		return eventHistory(ctx, tx, *event.UserID, kind, seconds, path)
	})
	if err != nil {
		return fmt.Errorf("evaluate rule %d: %w", rule.ID, err)
	}
	if !matched {
		return nil
	}
	var execution int64
	err = tx.QueryRow(ctx, `INSERT INTO rule_executions(rule_id,user_id,event_id,status,matched_at,dedupe_key,created_at,updated_at)
 VALUES($1,$2,$3,'matched',now(),$4,now(),now()) ON CONFLICT(dedupe_key) DO UPDATE SET
 status='matched',matched_at=now(),updated_at=now(),error_message=NULL WHERE rule_executions.status<>'matched'
 RETURNING id`, rule.ID, event.UserID, eventID, key).Scan(&execution)
	if errors.Is(err, pgx.ErrNoRows) {
		return nil
	}
	if err != nil {
		return err
	}
	summary, err := applyTagOutcomes(ctx, tx, rule.ID, event.UserID, execution)
	if err != nil {
		return err
	}
	if rule.Outcome == "create_bonus_candidate" {
		op := fields{"operation": rule.Outcome, "status": "noop", "reason": "event_has_no_user"}
		counter := "noop_count"
		if event.UserID != nil {
			bonus := commandNumber(rule.Bonus)
			if bonus <= 0 {
				return badCommand(409, "Invalid bonus outcome.")
			}
			// A bonus posting also emits a ledger event. A rule must not
			// recursively issue another bonus from that same outcome.
			details, _ := event.Fields["event_details"].(map[string]any)
			if event.Fields["event_type"] == "ledger.entry.created" && details["transaction_type"] == "bonus_issue" {
				op["reason"] = "bonus_ledger_event"
			} else {
				out, err := issueBonus(ctx, tx, rule.ID, *event.UserID, fields{"bonus_id": rule.Bonus, "source_type": "rule", "meta": map[string]any{"rule_id": rule.ID, "rule_execution_id": execution, "event_id": eventID}})
				if err != nil {
					return err
				}
				row, ok := out.body["data"].(map[string]any)
				if !ok || row["id"] == nil {
					return badCommand(409, "Missing bonus outcome.")
				}
				op = fields{"operation": rule.Outcome, "status": "applied", "bonus_id": bonus, "user_bonus_id": row["id"]}
				counter = "applied_count"
			}
		}
		summary["processed"] = summary["processed"].(int) + 1
		summary[counter] = summary[counter].(int) + 1
		summary["operations"] = append([]fields{op}, summary["operations"].([]fields)...)
	}
	data, err := json.Marshal(fields{"event_id": eventID, "event_type": event.Fields["event_type"], "user_id": event.UserID, "tag_outcomes": summary})
	if err != nil {
		return err
	}
	_, err = tx.Exec(ctx, "UPDATE rule_executions SET context_json=$2::json WHERE id=$1", execution, string(data))
	return err
}

func eventHistory(ctx context.Context, tx pgx.Tx, user int64, kind string, seconds int64, path string) (*big.Rat, error) {
	const filter = ` FROM events WHERE user_id=$1 AND ($2::text='' OR event_type=$2)
 AND event_type NOT IN ('game.favorite.added','game.favorite.removed','favorites.viewed','favorites.game.opened','favorites.see_all.clicked')
 AND timestamp>=now()-$3::bigint*interval '1 second'`
	if path == "" {
		var count int64
		err := tx.QueryRow(ctx, "SELECT count(*)"+filter, user, kind, seconds).Scan(&count)
		return new(big.Rat).SetInt64(count), err
	}
	rows, err := tx.Query(ctx, "SELECT coalesce(event_details::text,'null')"+filter, user, kind, seconds)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	sum := new(big.Rat)
	for rows.Next() {
		var raw string
		if err = rows.Scan(&raw); err != nil {
			return nil, err
		}
		var details any
		if err = decodeRuleJSON(raw, &details); err != nil {
			return nil, err
		}
		sum.Add(sum, rules.SumTerm(details, path))
	}
	return sum, rows.Err()
}

type tagOutcome struct {
	ID, TagID int64
	Operation string
}

func applyTagOutcomes(ctx context.Context, tx pgx.Tx, rule int64, user *int64, execution int64) (fields, error) {
	rows, err := tx.Query(ctx, "SELECT id,tag_id,operation FROM rule_tag_outcomes WHERE rule_id=$1 AND is_active ORDER BY id FOR SHARE", rule)
	if err != nil {
		return nil, err
	}
	outcomes, err := pgx.CollectRows(rows, pgx.RowToStructByPos[tagOutcome])
	if err != nil {
		return nil, err
	}
	operations := make([]fields, 0, len(outcomes))
	applied, failed := 0, 0
	for _, o := range outcomes {
		op := fields{"rule_tag_outcome_id": o.ID, "tag_id": o.TagID, "operation": o.Operation, "status": "noop", "reason": "event_has_no_user"}
		operations = append(operations, op)
		if user == nil {
			continue
		}
		var active bool
		err = tx.QueryRow(ctx, "SELECT is_active AND deleted_at IS NULL FROM tags WHERE id=$1 FOR UPDATE", o.TagID).Scan(&active)
		if err != nil && !errors.Is(err, pgx.ErrNoRows) {
			return nil, err
		}
		if !active {
			failed++
			op["status"], op["reason"] = "failed", "Tag not found or inactive."
			continue
		}
		change, err := applyAssignment(ctx, tx, *user, o.TagID, o.Operation, rule, &execution)
		if err != nil {
			return nil, err
		}
		op["reason"], op["user_tag_id"] = change.Reason, change.ID
		if change.Applied {
			applied++
			op["status"] = "applied"
		}
	}
	return fields{"processed": len(operations), "applied_count": applied, "noop_count": len(operations) - applied - failed, "failed_count": failed, "operations": operations}, nil
}
