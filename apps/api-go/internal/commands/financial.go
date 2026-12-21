package commands

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"net"
	"net/http"
	"strconv"
	"strings"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/ledger"
)

type financialCommand func(context.Context, pgx.Tx, int64, int64, fields) (emailResult, error)

func (s apiService) payment(admin bool, run financialCommand) http.HandlerFunc {
	return s.financial(admin, func(ctx context.Context, tx pgx.Tx, actor, id int64, input fields) (emailResult, error) {
		options, err := s.runtime.WithProvider(ctx, tx, "cpay")
		if err != nil {
			return emailResult{}, err
		}
		if options.SandboxDeposits {
			var live bool
			if err = tx.QueryRow(ctx, `SELECT EXISTS(SELECT 1 FROM providers p JOIN provider_credentials pc ON pc.provider_id=p.id WHERE p.slug IN ('slotegrator','cpay'))`).Scan(&live); err != nil {
				return emailResult{}, err
			}
			options.SandboxDeposits = !live
		}
		return run(context.WithValue(ctx, deliveryContext{}, options), tx, actor, id, input)
	})
}

func (s apiService) financial(admin bool, run financialCommand) http.HandlerFunc {
	return func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Cache-Control", "private, no-store")
		guard := s.playerAccess
		if admin {
			guard = s.adminActor
		}
		actor, ok := guard(w, r)
		if !ok {
			return
		}
		if !admin && actor.Role != "player" {
			send(w, 403, fields{"message": "This action is unauthorized."})
			return
		}
		var input fields
		if r.ContentLength != 0 {
			input, ok = catalogInput(w, r)
			if !ok {
				return
			}
		}
		if meta, ok := input["meta"].(map[string]any); ok && len(meta) > 0 {
			host, _, _ := net.SplitHostPort(r.RemoteAddr)
			meta["ip"] = host
			meta["user_agent"] = r.UserAgent()
		}
		id, _ := strconv.ParseInt(r.PathValue("id"), 10, 64)
		var out emailResult
		err := pgx.BeginFunc(r.Context(), s.main, func(tx pgx.Tx) error {
			var err error
			ctx := r.Context()
			ctx = context.WithValue(ctx, deliveryContext{}, s.runtime)

			out, err = run(ctx, tx, actor.ID, id, input)
			return err
		})
		var ce *catalogError
		switch {
		case err == nil:
			send(w, out.status, out.body)
		case errors.As(err, &ce):
			send(w, ce.status, ce.body)
		case errors.Is(err, ledger.ErrInsufficient):
			send(w, 422, fields{"message": "Insufficient funds.", "code": "INSUFFICIENT_FUNDS"})
		case errors.Is(err, ledger.ErrMissing):
			send(w, 404, fields{"message": "Wallet not found.", "code": "WALLET_NOT_FOUND"})
		case errors.Is(err, pgx.ErrNoRows):
			send(w, 404, fields{"message": ""})
		default:
			fail(w, err)
		}
	}
}
func commandNumber(raw any) int64 {
	switch raw.(type) {
	case string, json.Number:
		n, err := strconv.ParseInt(strings.TrimSpace(fmt.Sprint(raw)), 10, 64)
		if err == nil {
			return n
		}
	}
	return 0
}
func commandRow(ctx context.Context, tx pgx.Tx, sql string, args ...any) (map[string]any, error) {
	rows, err := tx.Query(ctx, sql, args...)
	if err != nil {
		return nil, err
	}
	return pgx.CollectExactlyOneRow(rows, pgx.RowToMap)
}
func badCommand(status int, message string) error {
	return &catalogError{status, fields{"message": message}}
}
