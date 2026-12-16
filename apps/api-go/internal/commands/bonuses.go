package commands

import (
	"context"
	"encoding/json"
	"fmt"
	"math/big"
	"regexp"
	"slices"
	"strconv"
	"strings"
	"unicode/utf8"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/catalogsql"
)

var bonusResource = catalogResource{"bonuses", "Bonus", []string{
	"code", "name", "description", "type", "status", "currency_id", "amount_minor", "percentage",
	"max_bonus_amount_minor", "min_deposit_amount_minor", "wagering_multiplier", "validity_hours",
	"wallet_mode", "bonus_mode", "win_mode", "completion_mode", "is_claimable", "bonus_config_json",
}}
var bonusCode = regexp.MustCompile(`^[a-zA-Z0-9_.-]+$`)
var decimalText = regexp.MustCompile(`^[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)(?:[eE][+-]?[0-9]{1,3})?$`)

func decimalValue(v any) (*big.Rat, bool) {
	raw := fmt.Sprint(v)
	if !decimalText.MatchString(raw) {
		return nil, false
	}
	return new(big.Rat).SetString(raw)
}

func bonusInput(ctx context.Context, tx pgx.Tx, id int64, in fields) (fields, error) {
	current := fields{}
	if id != 0 {
		// The caller already holds the definition lock. Missing keys retain
		// their stored value, including policy defaults used by validation.
		if err := tx.QueryRow(ctx, `SELECT json_build_object('type',type,'amount_minor',amount_minor,'percentage',percentage,
    'bonus_config_json',bonus_config_json,'wallet_mode',wallet_mode,'bonus_mode',bonus_mode,'win_mode',win_mode,
    'completion_mode',completion_mode) FROM bonuses WHERE id=$1`, id).Scan(&current); err != nil {
			return nil, err
		}
	}
	patch := fields{}
	var validation fieldErrors
	for _, key := range bonusResource.columns {
		value, present := in[key]
		required := key == "code" || key == "name" || key == "type" || key == "status"
		if !present && (!required || id != 0) {
			continue
		}
		if s, ok := value.(string); ok {
			value = strings.TrimSpace(s)
			if value == "" {
				value = nil
			}
		}
		label := "The " + strings.ReplaceAll(key, "_", " ") + " field "
		bad := func(reason string) { validation.add(key, label+reason+".") }
		if value == nil {
			if required {
				if id == 0 {
					bad("is required")
				} else {
					bad("must be a string")
				}
			} else if key == "is_claimable" {
				patch[key] = false
			} else {
				patch[key] = nil
			}
			continue
		}
		patch[key] = value
		switch key {
		case "amount_minor", "min_deposit_amount_minor", "max_bonus_amount_minor", "currency_id", "validity_hours":
			n, err := strconv.ParseInt(fmt.Sprint(value), 10, 64)
			if err != nil {
				bad("must be an integer")
				continue
			}
			if key == "currency_id" {
				var exists bool
				if err = tx.QueryRow(ctx, "SELECT EXISTS(SELECT 1 FROM currencies WHERE id=$1)", n).Scan(&exists); err != nil {
					return nil, err
				}
				if !exists {
					validation.add(key, "The selected currency id is invalid.")
				}
			} else if key == "validity_hours" {
				if n < 1 {
					bad("must be at least 1")
				}
			} else if n < 0 {
				bad("must be at least 0")
			}
			patch[key] = n
		case "percentage", "wagering_multiplier":
			n, ok := decimalValue(value)
			if !ok {
				bad("must be a number")
			} else if n.Sign() < 0 {
				bad("must be at least 0")
			}
			patch[key] = fmt.Sprint(value)
		case "is_claimable":
			switch value {
			case true, "1", json.Number("1"):
				patch[key] = true
			case false, "0", json.Number("0"):
				patch[key] = false
			default:
				bad("must be true or false")
			}
		case "bonus_config_json":
			switch value.(type) {
			case map[string]any, []any:
			default:
				bad("must be an array")
			}
		default:
			text, ok := value.(string)
			if !ok {
				bad("must be a string")
				continue
			}
			if (key == "name" || key == "code") && utf8.RuneCountInString(text) > 191 {
				bad("must not be greater than 191 characters")
			}
			if key == "code" && !bonusCode.MatchString(text) {
				bad("format is invalid")
			}
			if allowed := catalogsql.BonusFilters[key+"_options"]; allowed != nil && !slices.Contains(allowed, text) {
				validation.add(key, "The selected "+strings.ReplaceAll(key, "_", " ")+" is invalid.")
			}
		}
	}
	if err := validateBonusPolicy(current, patch, &validation); err != nil {
		return nil, err
	}
	if id == 0 && patch["is_claimable"] == nil {
		patch["is_claimable"] = false
	}
	if config := patch["bonus_config_json"]; config != nil {
		data, err := json.Marshal(config)
		if err != nil {
			return nil, err
		}
		patch["bonus_config_json"] = string(data)
	}
	return patch, nil
}

func validateBonusPolicy(current, patch fields, v *fieldErrors) error {
	value := func(key string) any {
		if val, set := patch[key]; set {
			return val
		}
		return current[key]
	}
	switch value("type") {
	case "deposit", "cashback":
		if value("amount_minor") == nil && value("percentage") == nil {
			v.add("amount_minor", "Either amount_minor or percentage is required for this bonus type.")
		}
	case "no_deposit":
		if value("amount_minor") == nil {
			v.add("amount_minor", "amount_minor is required for no_deposit bonus type.")
		}
		for key, fallback := range map[string]string{"wallet_mode": "bonus_first", "bonus_mode": "sticky", "win_mode": "lock_to_bonus", "completion_mode": "release_locked_winnings_and_forfeit_bonus_remainder"} {
			if _, explicit := patch[key]; !explicit && current[key] == nil {
				patch[key] = fallback
			}
		}
	case "free_spins":
		config, _ := value("bonus_config_json").(map[string]any)
		count, ok := decimalValue(config["spins_count"])
		if !ok || count.Cmp(big.NewRat(1, 1)) < 0 {
			v.add("bonus_config_json", "free_spins bonus requires bonus_config_json.spins_count >= 1.")
		}
	}
	return v.err()
}
