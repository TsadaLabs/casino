package rules

import (
	"encoding/json"
	"math/big"
	"testing"
)

func testNode(kind string, params map[string]any) map[string]any {
	return map[string]any{"id": "case", "type": kind, "enabled": true, "negate": false, "params": params}
}
func TestHistoryAndNestedDecimals(t *testing.T) {
	id := int64(3)
	event := Event{UserID: &id}
	term := SumTerm(map[string]any{"items": []any{map[string]any{"points": json.Number("9007199254740993")}}}, "items.0.points")
	node := testNode("aggregate_sum", map[string]any{"event_type": "fixture", "value_path": "items.0.points", "value": "9007199254740992", "operator": ">", "period": map[string]any{"unit": "hours", "value": json.Number("2")}})
	result, err := Evaluate(node, event, func(kind string, seconds int64, path string) (*big.Rat, error) {
		if kind != "fixture" || seconds != 7200 || path != "items.0.points" {
			t.Fatal("wrong history scope")
		}
		return term, nil
	})
	if !result || err != nil {
		t.Fatal("lost numeric precision")
	}
	if result, err = Evaluate(node, Event{}, nil); err != nil || result {
		t.Fatal("missing user matched history")
	}
}
func TestGroupsAndValidation(t *testing.T) {
	leaf := testNode("event_field", map[string]any{"field": "source", "operator": "contains", "value": "other"})
	leaf["enabled"] = false
	group := testNode("group", map[string]any{"operator": "OR", "conditions": []any{leaf}})
	if yes, err := Evaluate(group, Event{}, nil); yes || err != nil {
		t.Fatal("empty enabled group must be false")
	}
	group["negate"] = true
	if yes, err := Evaluate(group, Event{}, nil); !yes || err != nil {
		t.Fatal("negation lost")
	}
	leaf["enabled"] = 1
	if err := Validate(group); err == nil || err.Error() != "conditions_json.params.conditions[0].enabled must be a boolean" {
		t.Fatal("unexpected nested validation path")
	}
}
func TestComparisonModes(t *testing.T) {
	if !compare(int64(7), "equals", "7") || compare(int64(7), "in", []any{"7"}) || !compare(int64(7), "in", []any{json.Number("7")}) {
		t.Fatal("strict inclusion and numeric comparison disagree")
	}
	if !compare("abc", "contains", "bc") || compare(nil, "contains", "") {
		t.Fatal("non-string containment")
	}
}

func TestHistoryPeriod(t *testing.T) {
	for _, value := range []string{"1.5", "0", "-1", "9223372036854775808", "999999999999"} {
		node := testNode("aggregate_sum", map[string]any{"event_type": "fixture", "value_path": "points", "value": "1", "operator": ">", "period": map[string]any{"unit": "days", "value": json.Number(value)}})
		if Validate(node) == nil {
			t.Errorf("accepted period %s", value)
		}
	}
}
