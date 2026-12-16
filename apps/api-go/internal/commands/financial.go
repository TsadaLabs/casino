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

func (s pilot) registerFinancial(mux *routeMux) {
	mux.HandleFunc("POST /api/hooks/slotegrator", s.slotHook)
	mux.HandleFunc("POST /api/hooks/cpay", s.cpayHook)
	mux.HandleFunc("POST /api/player/wallets/{id}/deposit-address", s.financial(false, depositAddress))
	mux.HandleFunc("POST /api/player/deposit-requests", s.financial(false, paymentCommand(false)))
	mux.HandleFunc("POST /api/player/withdrawal-requests", s.financial(false, paymentCommand(true)))
	mux.HandleFunc("POST /api/admin/withdrawal-requests/{id}/approve", s.financial(true, reviewWithdrawal(true)))
	mux.HandleFunc("POST /api/admin/withdrawal-requests/{id}/reject", s.financial(true, reviewWithdrawal(false)))
	mux.HandleFunc("POST /api/admin/players/{id}/bonuses", s.financial(true, issueBonus))
	mux.HandleFunc("POST /api/player/bonuses/{id}/cancel", s.financial(false, cancelBonus))
}

func (s pilot) financial(admin bool, run financialCommand) http.HandlerFunc {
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
			if s.runtime != nil {
				ctx = context.WithValue(ctx, deliveryContext{}, s.runtime)
			}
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
