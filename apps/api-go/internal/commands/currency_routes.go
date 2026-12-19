package commands

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"net/http"
	"strconv"
	"strings"
	"unicode/utf8"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/catalogsql"
)

var currencyRoute = catalogResource{"provider_currency_routes", "ProviderCurrencyRoute", []string{
	"provider_id", "currency_id", "provider_currency_code", "cpay_currency_id", "network_code", "network_label", "direction", "is_active", "meta",
}}

func (s apiService) editCurrencyRoute(w http.ResponseWriter, r *http.Request) {
	if _, ok := s.adminActor(w, r); !ok {
		return
	}
	var input fields
	if r.Method != "DELETE" {
		var ok bool
		if input, ok = catalogInput(w, r); !ok {
			return
		}
	}
	ctx := r.Context()
	var result map[string]any
	err := pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
		var id int64
		var cpay bool
		if raw := r.PathValue("id"); raw != "" {
			n, err := strconv.ParseInt(raw, 10, 64)
			if err != nil {
				return missingRow(currencyRoute.model, raw)
			}
			id = n
			err = tx.QueryRow(ctx, `SELECT p.slug='cpay' AND p.type='payment'
      FROM provider_currency_routes r JOIN providers p ON p.id=r.provider_id WHERE r.id=$1 FOR UPDATE OF r`, id).Scan(&cpay)
			if errors.Is(err, pgx.ErrNoRows) {
				return missingRow(currencyRoute.model, raw)
			}
			if err != nil {
				return err
			}
			if r.Method == "DELETE" {
				_, err = tx.Exec(ctx, "DELETE FROM provider_currency_routes WHERE id=$1", id)
				return err
			}
		}
		patch, err := currencyRouteInput(ctx, tx, input, id != 0, cpay)
		if err != nil {
			return err
		}
		id, err = currencyRoute.save(ctx, tx, id, patch)
		if err != nil {
			return err
		}
		result, err = readResource(ctx, tx, catalogsql.CurrencyRouteSelect+" AND h.id=$1", id)
		return err
	})
	var rejection *catalogError
	switch {
	case errors.As(err, &rejection):
		send(w, rejection.status, rejection.body)
	case err != nil:
		fail(w, err)
	case r.Method == "DELETE":
		w.WriteHeader(204)
	case r.Method == "POST":
		send(w, 201, fields{"data": result})
	default:
		send(w, 200, fields{"data": result})
	}
}

func currencyRouteInput(ctx context.Context, tx pgx.Tx, input fields, partial, cpay bool) (fields, error) {
	patch := fields{}
	var validation fieldErrors
	var providerID, bySlug int64
	for _, key := range []string{"provider_id", "provider_slug", "currency_id", "provider_currency_code", "cpay_currency_id", "network_code", "network_label", "direction", "is_active", "meta"} {
		value, present := input[key]
		label := strings.ReplaceAll(key, "_", " ")
		bad := func(reason string) { validation.add(key, "The "+label+" field "+reason+".") }
		invalid := func() { validation.add(key, "The selected "+label+" is invalid.") }
		if str, ok := value.(string); ok {
			value = strings.TrimSpace(str)
			if value == "" {
				value = nil
			}
		}
		if !partial && value == nil {
			switch key {
			case "provider_slug":
				if input["provider_id"] == nil {
					bad("is required when provider id is not present")
				}
				if !present || input["provider_id"] == nil {
					continue
				}
			case "currency_id", "provider_currency_code", "network_code", "direction":
				bad("is required")
				continue
			case "provider_id":
				continue
			}
		}
		if !present {
			continue
		}
		if value == nil && (key == "network_label" || key == "meta" || key == "cpay_currency_id") {
			if key != "cpay_currency_id" {
				patch[key] = nil
			}
			continue
		}
		switch key {
		case "provider_id", "currency_id":
			n, err := strconv.ParseInt(fmt.Sprint(value), 10, 64)
			if err != nil {
				bad("must be an integer")
				continue
			}
			var exists bool
			table := "currencies"
			if key == "provider_id" {
				table = "providers"
				providerID = n
			} else {
				patch[key] = n
			}
			if err = tx.QueryRow(ctx, "SELECT EXISTS(SELECT 1 FROM "+table+" WHERE id=$1)", n).Scan(&exists); err != nil {
				return nil, err
			}
			if !exists {
				invalid()
			}
		case "is_active":
			switch value {
			case true, "1", json.Number("1"):
				patch[key] = true
			case false, "0", json.Number("0"):
				patch[key] = false
			default:
				bad("must be true or false")
			}
		case "meta":
			switch value.(type) {
			case map[string]any, []any:
				encoded, err := json.Marshal(value)
				if err != nil {
					return nil, err
				}
				patch[key] = string(encoded)
			default:
				bad("must be an array")
			}
		default:
			str, ok := value.(string)
			if !ok {
				bad("must be a string")
				continue
			}
			max := map[string]int{"provider_slug": 255, "provider_currency_code": 64, "cpay_currency_id": 64, "network_code": 64, "network_label": 128}[key]
			if max != 0 && utf8.RuneCountInString(str) > max {
				bad(fmt.Sprintf("must not be greater than %d characters", max))
				continue
			}
			switch key {
			case "provider_slug":
				err := tx.QueryRow(ctx, "SELECT id FROM providers WHERE slug=$1", str).Scan(&bySlug)
				if errors.Is(err, pgx.ErrNoRows) {
					invalid()
				} else if err != nil {
					return nil, err
				}
			case "cpay_currency_id":
				var exists bool
				if err := tx.QueryRow(ctx, "SELECT EXISTS(SELECT 1 FROM cpay_currencies WHERE cpay_currency_id=$1)", str).Scan(&exists); err != nil {
					return nil, err
				}
				if !exists {
					invalid()
				}
				patch[key] = str
			case "network_code", "provider_currency_code":
				patch[key] = strings.ToUpper(str)
			case "direction":
				if str != "deposit" && str != "withdraw" && str != "both" {
					invalid()
				}
				patch[key] = str
			default:
				patch[key] = str
			}
		}
	}
	if err := validation.err(); err != nil {
		return nil, err
	}
	// A PUT validates supplied provider references but retains the original
	// provider. A null Cpay reference on update retains the existing mapping.
	if !partial {
		if providerID != 0 && bySlug != 0 && providerID != bySlug {
			return nil, validationError("provider_slug", "The provider_slug does not match the provider_id.")
		}
		if providerID == 0 {
			providerID = bySlug
		}
		if err := tx.QueryRow(ctx, "SELECT slug='cpay' AND type='payment' FROM providers WHERE id=$1 FOR SHARE", providerID).Scan(&cpay); err != nil {
			return nil, err
		}
		patch["provider_id"] = providerID
		if cpay && patch["cpay_currency_id"] == nil {
			return nil, validationError("cpay_currency_id", "The cpay_currency_id field is required for CPAY routes.")
		}
	}
	if !cpay {
		delete(patch, "cpay_currency_id")
	}
	return patch, nil
}
