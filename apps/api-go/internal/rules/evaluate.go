package rules

import (
	"errors"
	"fmt"
	"math/big"
	"reflect"
	"strconv"
	"strings"
)

type Event struct {
	UserID *int64
	Fields map[string]any
}

// History is scoped to the event's user. The callback never receives SQL.
type History func(eventType string, seconds int64, path string) (*big.Rat, error)

func Evaluate(node map[string]any, event Event, history History) (bool, error) {
	if err := Validate(node); err != nil {
		return false, err
	}
	return evaluate(node, event, history)
}

func evaluate(node map[string]any, event Event, history History) (bool, error) {
	if !node["enabled"].(bool) {
		return true, nil
	}
	kind := node["type"].(string)
	params := node["params"].(map[string]any)
	op, _ := params["operator"].(string)
	var matched bool
	switch kind {
	case "group":
		anyMatch, allMatch, enabled := false, true, false
		for _, v := range params["conditions"].([]any) {
			child := v.(map[string]any)
			if !child["enabled"].(bool) {
				continue
			}
			enabled = true
			result, err := evaluate(child, event, history)
			if err != nil {
				return false, err
			}
			allMatch = allMatch && result
			anyMatch = anyMatch || result
		}
		matched = enabled && allMatch
		if strings.EqualFold(op, "OR") {
			matched = anyMatch
		}
	case "event_field":
		key := params["field"].(string)
		var value any
		switch key {
		case "user_id":
			if event.UserID != nil {
				value = *event.UserID
			}
		case "event_type", "source", "provider_name", "error_code":
			value = event.Fields[key]
		default:
			if path, ok := strings.CutPrefix(key, "event_details."); ok {
				value = lookup(event.Fields["event_details"], path)
			}
		}
		matched = compare(value, strings.ToLower(op), params["value"])
	default:
		if event.UserID != nil {
			if history == nil {
				return false, errors.New("missing rule history")
			}
			period := params["period"].(map[string]any)
			n, _ := number(period["value"])
			unit := map[string]int64{"seconds": 1, "hours": 3600, "days": 86400}[period["unit"].(string)]
			seconds := new(big.Int).Quo(n.Num(), n.Denom())
			seconds.Mul(seconds, big.NewInt(unit))
			if !seconds.IsInt64() {
				return false, errors.New("period too large")
			}
			eventType, _ := params["event_type"].(string)
			path := ""
			if kind == "aggregate_sum" {
				path = params["value_path"].(string)
			}
			actual, err := history(eventType, seconds.Int64(), path)
			if err != nil {
				return false, err
			}
			switch kind {
			case "inactivity":
				matched = actual.Sign() == 0
			case "unique_user_event":
				maximum, _ := number(params["max_occurrences"])
				matched = actual.Cmp(maximum) <= 0
			default:
				threshold, _ := number(params["value"])
				if kind == "aggregate_count" {
					threshold = new(big.Rat).SetInt(new(big.Int).Quo(threshold.Num(), threshold.Denom()))
				}
				matched = ordered(actual.Cmp(threshold), op)
			}
		}
	}
	return matched != node["negate"].(bool), nil
}

func lookup(value any, path string) any {
	for {
		head, tail, more := strings.Cut(path, ".")
		switch obj := value.(type) {
		case map[string]any:
			if item, ok := obj[path]; ok {
				return item
			}
			value = obj[head]
		case []any:
			i, err := strconv.Atoi(head)
			if err != nil || i < 0 || i >= len(obj) {
				return nil
			}
			value = obj[i]
		default:
			return nil
		}
		if !more {
			return value
		}
		path = tail
	}
}

// SumTerm ignores absent and nonnumeric event details.
func SumTerm(details any, path string) *big.Rat {
	if n, ok := number(lookup(details, path)); ok {
		return n
	}
	return new(big.Rat)
}

func ordered(cmp int, op string) bool {
	switch op {
	case "gt", ">":
		return cmp > 0
	case "gte", ">=":
		return cmp >= 0
	case "lt", "<":
		return cmp < 0
	case "lte", "<=":
		return cmp <= 0
	case "==", "equals", "eq":
		return cmp == 0
	case "!=", "neq", "not_equals":
		return cmp != 0
	}
	return false
}

func compare(a any, op string, b any) bool {
	switch op {
	case "contains":
		text, ok := a.(string)
		sub, valid := b.(string)
		return ok && valid && strings.Contains(text, sub)
	case "in":
		list, _ := b.([]any)
		for _, v := range list {
			if reflect.DeepEqual(a, v) {
				return true
			}
			if _, ok := a.(int64); ok {
				if _, str := v.(string); !str && fmt.Sprint(a) == fmt.Sprint(v) {
					return true
				}
			}
		}
		return false
	}
	left, ln := number(a)
	right, rn := number(b)
	if ln && rn {
		return ordered(left.Cmp(right), op)
	}
	equal := reflect.DeepEqual(a, b)
	switch op {
	case "eq", "equals", "==":
		return equal
	case "neq", "not_equals", "!=":
		return !equal
	}
	if !ln {
		left = new(big.Rat)
	}
	if !rn {
		right = new(big.Rat)
	}
	return ordered(left.Cmp(right), op)
}
