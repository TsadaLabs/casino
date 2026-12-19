package commands

import (
	"encoding/json"
	"errors"
	"fmt"
	"net/http"
	"regexp"
	"strconv"
	"strings"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/catalogsql"
)

const thresholdKey = "manual_approval_threshold_major"

var unsignedDecimal = regexp.MustCompile(`^[0-9]+(?:\.[0-9]+)?$`)

func thresholdMinor(raw string, precision int) (int64, error) {
	if !unsignedDecimal.MatchString(raw) {
		return 0, validationError(thresholdKey, "The manual approval threshold must be a valid positive decimal number.")
	}
	whole, fraction, _ := strings.Cut(raw, ".")
	if precision < 0 || precision > 18 {
		return 0, validationError(thresholdKey, "Unsupported currency precision.")
	}
	if len(fraction) > precision {
		return 0, validationError(thresholdKey, fmt.Sprintf("The manual approval threshold must not have more than %d decimal places.", precision))
	}
	minor, err := strconv.ParseInt(whole+fraction+strings.Repeat("0", precision-len(fraction)), 10, 64)
	if err != nil {
		return 0, validationError(thresholdKey, "The manual approval threshold is too large.")
	}
	return minor, nil
}

func (s apiService) editThreshold(w http.ResponseWriter, r *http.Request) {
	if _, ok := s.adminActor(w, r); !ok {
		return
	}
	in, ok := catalogInput(w, r)
	if !ok {
		return
	}
	var v fieldErrors
	enabled := false
	const flag = "manual_approval_enabled"
	switch in[flag] {
	case true, "1", json.Number("1"):
		enabled = true
	case false, "0", json.Number("0"):
	case nil, "":
		v.add(flag, "The manual approval enabled field is required.")
	default:
		v.add(flag, "The manual approval enabled field must be true or false.")
	}
	raw := strings.TrimSpace(fmt.Sprint(in[thresholdKey]))
	if in[thresholdKey] == nil || raw == "" {
		v.add(thresholdKey, "The manual approval threshold major field is required.")
	} else if n, ok := decimalValue(raw); !ok {
		v.add(thresholdKey, "The manual approval threshold major field must be a number.")
	} else if n.Sign() < 0 {
		v.add(thresholdKey, "The manual approval threshold major field must be at least 0.")
	}
	ctx := r.Context()
	var data json.RawMessage
	// The currency used to scale the input and the returned currency must
	// belong to the same snapshot. No withdrawal or posting is issued here.
	err := pgx.BeginTxFunc(ctx, s.main, pgx.TxOptions{IsoLevel: pgx.RepeatableRead}, func(tx pgx.Tx) error {
		if err := v.err(); err != nil {
			return err
		}
		var precision int
		if err := tx.QueryRow(ctx, "SELECT coalesce((SELECT precision FROM ("+catalogsql.DefaultCurrency+" FOR SHARE) c),2)").Scan(&precision); err != nil {
			return err
		}
		minor, err := thresholdMinor(raw, precision)
		if err != nil {
			return err
		}
		updated, err := tx.Exec(ctx, `UPDATE settings SET payload=CASE WHEN name='manual_approval_enabled'
   THEN to_json($1::boolean) ELSE to_json($2::bigint) END,updated_at=now()
   WHERE "group"='withdrawal' AND name IN ('manual_approval_enabled','manual_approval_threshold_minor') AND NOT locked`, enabled, minor)
		if err != nil {
			return err
		}
		if updated.RowsAffected() != 2 {
			return &catalogError{409, fields{"message": "Missing or locked withdrawal settings."}}
		}
		return tx.QueryRow(ctx, catalogsql.WithdrawalSettings).Scan(&data)
	})
	var rejection *catalogError
	if errors.As(err, &rejection) {
		send(w, rejection.status, rejection.body)
		return
	}
	if err != nil {
		fail(w, err)
		return
	}
	send(w, 200, fields{"data": data})
}
