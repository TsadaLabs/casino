package commands

import (
	"encoding/json"

	"fmt"

	"regexp"
	"strconv"
	"strings"

	"open-casino/api-go/internal/rules"
)

var ruleCode = regexp.MustCompile("^[a-z0-9_.-]+$")
var ruleResource = catalogResource{"rules", "Rule", []string{"name", "code", "description", "entity_type", "trigger_type", "event_type", "conditions_json", "is_active", "priority", "cooldown_seconds", "outcome_type", "outcome_payload_json"}}

// Laravel replaces optional fields with defaults on PUT.
func ruleInput(in fields) (fields, error) {
	out := fields{}
	for _, f := range []struct {
		key      string
		max      int
		required bool
	}{
		{"name", 191, true}, {"code", 191, true}, {"description", 0, false}, {"entity_type", 64, true}, {"trigger_type", 64, true}, {"event_type", 128, false}, {"outcome_type", 64, false},
	} {
		value, err := textField(in, f.key, f.max, f.required)
		if err != nil {
			return nil, err
		}
		if f.key == "code" && !ruleCode.MatchString(value) {
			return nil, validationError(f.key, "The code field format is invalid.")
		}
		if value == "" {
			out[f.key] = nil
		} else {
			out[f.key] = value
		}
	}
	if kind, _ := out["event_type"].(string); rules.AnalyticsOnly(kind) {
		return nil, validationError("event_type", "Favorites events are for analytics only.")
	}
	condition, ok := in["conditions_json"].(map[string]any)
	if !ok || len(condition) == 0 {
		return nil, validationError("conditions_json", "The conditions json field is required.")
	}
	if err := rules.Validate(condition); err != nil {
		return nil, validationError("conditions_json", err.Error())
	}
	for _, key := range []string{"conditions_json", "outcome_payload_json"} {
		switch v := in[key].(type) {
		case nil:
			out[key] = nil
		case map[string]any, []any:
			raw, err := json.Marshal(v)
			if err != nil {
				return nil, err
			}
			out[key] = string(raw)
		default:
			return nil, validationError(key, "The outcome payload json field must be an array.")
		}
	}
	active, err := activeFlag(in["is_active"])
	if err != nil {
		return nil, err
	}
	out["is_active"] = active
	for _, f := range []struct {
		key           string
		fallback, max int
	}{{"priority", 100, 999999}, {"cooldown_seconds", 0, 31536000}} {
		value := in[f.key]
		if value == nil || value == "" {
			out[f.key] = f.fallback
			continue
		}
		n, err := strconv.Atoi(fmt.Sprint(value))
		label := "The " + strings.ReplaceAll(f.key, "_", " ") + " field "
		if err != nil {
			return nil, validationError(f.key, label+"must be an integer.")
		}
		if n < 0 {
			return nil, validationError(f.key, label+"must be at least 0.")
		}
		if n > f.max {
			return nil, validationError(f.key, fmt.Sprintf("%smust not be greater than %d.", label, f.max))
		}
		out[f.key] = n
	}
	return out, nil
}
