// Package rules validates condition trees used by event delivery.
package rules

import (
	"encoding/json"
	"fmt"
	"math/big"
	"regexp"
	"slices"
	"strconv"
	"strings"
)

var types = []string{"group", "event_field", "aggregate_count", "aggregate_sum", "unique_user_event", "inactivity"}
var operators = []string{"equals", "not_equals", "eq", "==", "neq", "!=", "gt", ">", "gte", ">=", "lt", "<", "lte", "<=", "contains", "in"}
var comparisons = []string{">=", ">", "<", "<=", "==", "!="}
var decimalPattern = regexp.MustCompile(`^[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)(?:[eE][+-]?[0-9]{1,3})?$`)

// Do not round large integer event values through a binary float.
func number(value any) (*big.Rat, bool) {
	var s string
	switch v := value.(type) {
	case string:
		s = strings.TrimSpace(v)
	case json.Number:
		s = v.String()
	case int64:
		return new(big.Rat).SetInt64(v), true
	case int:
		return new(big.Rat).SetInt64(int64(v)), true
	default:
		return nil, false
	}
	if !decimalPattern.MatchString(s) {
		return nil, false
	}
	return new(big.Rat).SetString(s)
}

func AnalyticsOnly(kind string) bool {
	switch kind {
	case "game.favorite.added", "game.favorite.removed", "favorites.viewed", "favorites.game.opened", "favorites.see_all.clicked":
		return true
	}
	return false
}

func Validate(node map[string]any) error { return validateNode(node, "conditions_json", 0) }
func validateNode(node map[string]any, path string, depth int) error {
	if depth > 64 {
		return fmt.Errorf("%s exceeds maximum group depth", path)
	}
	for _, key := range []string{"id", "type"} {
		if text, _ := node[key].(string); strings.TrimSpace(text) == "" {
			return fmt.Errorf("%s.%s must be a non-empty string", path, key)
		}
	}
	for _, key := range []string{"enabled", "negate"} {
		if _, ok := node[key].(bool); !ok {
			return fmt.Errorf("%s.%s must be a boolean", path, key)
		}
	}
	kind := node["type"].(string)
	if !slices.Contains(types, kind) {
		return fmt.Errorf("%s.type must be one of: %s", path, strings.Join(types, ", "))
	}
	path += ".params"
	params, ok := node["params"].(map[string]any)
	if !ok {
		return fmt.Errorf("%s must be an object", path)
	}
	if eventType, _ := params["event_type"].(string); AnalyticsOnly(eventType) {
		return fmt.Errorf("%s.event_type is for analytics only", path)
	}
	required := func(key string) error {
		if text, _ := params[key].(string); strings.TrimSpace(text) == "" {
			return fmt.Errorf("%s.%s must be a non-empty string", path, key)
		}
		return nil
	}
	operator, _ := params["operator"].(string)
	switch kind {
	case "group":
		if err := required("operator"); err != nil {
			return err
		}
		if op := strings.ToUpper(operator); op != "AND" && op != "OR" {
			return fmt.Errorf("%s.operator must be AND or OR", path)
		}
		items, _ := params["conditions"].([]any)
		if len(items) == 0 {
			return fmt.Errorf("%s.conditions must be a non-empty array", path)
		}
		for index, item := range items {
			child, ok := item.(map[string]any)
			childPath := fmt.Sprintf("%s.conditions[%d]", path, index)
			if !ok {
				return fmt.Errorf("%s must be an object", childPath)
			}
			if err := validateNode(child, childPath, depth+1); err != nil {
				return err
			}
		}
		return nil
	case "event_field":
		if err := required("field"); err != nil {
			return err
		}
		if err := required("operator"); err != nil {
			return err
		}
		if !slices.Contains(operators, strings.ToLower(operator)) {
			return fmt.Errorf("%s.operator is not supported for event_field", path)
		}
		if _, ok := params["value"]; !ok {
			return fmt.Errorf("%s.value is required", path)
		}
		return nil
	case "unique_user_event":
		if err := required("event_type"); err != nil {
			return err
		}
		s := fmt.Sprint(params["max_occurrences"])
		if n, err := strconv.ParseInt(s, 10, 64); err != nil || strconv.FormatInt(n, 10) != s {
			return fmt.Errorf("%s.max_occurrences must be an integer", path)
		}
	default:
		if _, ok := params["event_type"].(string); !ok && params["event_type"] != nil {
			return fmt.Errorf("%s.event_type must be string or null", path)
		}
		if kind == "aggregate_sum" {
			if err := required("value_path"); err != nil {
				return err
			}
		}
		if kind != "inactivity" {
			if !slices.Contains(comparisons, operator) {
				return fmt.Errorf("%s.operator must be one of: %s", path, strings.Join(comparisons, ", "))
			}
			if _, ok := number(params["value"]); !ok {
				return fmt.Errorf("%s.value must be numeric", path)
			}
		}
	}
	period, ok := params["period"].(map[string]any)
	if !ok {
		return fmt.Errorf("%s.period must be an object", path)
	}
	n, ok := number(period["value"])
	if !ok || !n.IsInt() || !n.Num().IsInt64() || n.Sign() <= 0 {
		return fmt.Errorf("%s.period.value must be integer >= 1", path)
	}
	switch period["unit"] {
	case "seconds", "hours", "days":
		unit := map[string]int64{"seconds": 1, "hours": 3600, "days": 86400}[period["unit"].(string)]
		if n.Num().Int64() > 200000000000/unit {
			return fmt.Errorf("%s.period.value exceeds timestamp range", path)
		}
		return nil
	default:
		return fmt.Errorf("%s.period.unit must be one of: seconds, hours, days", path)
	}
}
