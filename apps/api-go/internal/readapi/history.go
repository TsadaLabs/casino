package readapi

import (
	"encoding/json"
	"fmt"
	"net/http"
	"slices"
	"strconv"
	"strings"
	"time"
)

// All projections, joins and filter names are fixed at registration. The
// principal comes from the authenticated session, never from a query parameter or cursor.
type historyView struct {
	sql      string
	model    string
	statuses []string
}

func (api catalog) registerHistory(mux *routeMux) {
	mux.HandleFunc("GET /api/admin/bets", api.protected(true, api.adminBets))
	mux.HandleFunc("GET /api/admin/bets/{bet}", api.protected(true, api.adminBetDetail))
	mux.HandleFunc("GET /api/player/bets/{bet}", api.protected(false, api.betDetail))
	for path, view := range map[string]historyView{
		"bets":                betView(betsSQL),
		"transactions":        {transactionsSQL, "Transaction", []string{"pending", "confirmed", "failed"}},
		"payments":            {paymentsSQL, "Payment", nil},
		"deposit-requests":    {depositSQL, "DepositRequest", []string{"pending", "processing", "confirmed", "failed", "cancelled"}},
		"withdrawal-requests": {withdrawalSQL, "WithdrawalRequest", []string{"pending_approval", "approved_auto", "approved_manual", "rejected", "processing", "confirmed", "failed"}},
	} {
		route := "GET /api/player/" + path
		handler := api.protected(false, func(w http.ResponseWriter, r *http.Request, user identity) {
			api.history(w, r, user, view)
		})
		mux.HandleFunc(route, handler)
		if strings.HasSuffix(path, "-requests") {
			mux.HandleFunc(route+"/{record}", handler)
		}
	}
}

type historyQuery struct {
	sql  string
	args []any
}

func (q *historyQuery) bind(value any) string {
	q.args = append(q.args, value)
	return "$" + strconv.Itoa(len(q.args))
}

func (v historyView) dateField() string {
	if v.model == "Bet" {
		return "last_transaction_at"
	}
	return "created_at"
}

func (q *historyQuery) paginate(p page) {
	direction, op := " DESC", "<"
	if p.backwards {
		direction, op = " ASC", ">"
	}
	field := "h." + p.key
	if p.id != nil {
		if p.created == nil {
			// DESC places null timestamps first in PostgreSQL.
			suffix := ""
			if !p.backwards {
				suffix = " OR " + field + " IS NOT NULL"
			}
			q.sql += " AND ((" + field + " IS NULL AND h.id" + op + q.bind(p.id) + ")" + suffix + ")"
		} else {
			suffix := ""
			if p.backwards {
				suffix = " OR " + field + " IS NULL"
			}
			q.sql += " AND ((" + field + ",h.id)" + op + "(" + q.bind(p.created) + "::timestamp," + q.bind(p.id) + "::bigint)" + suffix + ")"
		}
	}
	q.sql += " ORDER BY " + field + direction + ",h.id" + direction + " LIMIT " + q.bind(p.size+1)
}

func (api catalog) history(w http.ResponseWriter, r *http.Request, user identity, view historyView) {
	owner := "h.user_id"
	if view.model == "Bet" {
		owner = "h.player_id"
	}
	q := historyQuery{view.sql + " WHERE " + owner + "=$1", []any{user.ID}}
	var p page
	raw := r.PathValue("record")
	if raw != "" {
		id, err := strconv.ParseInt(raw, 10, 64)
		if err != nil {
			notFound(w, view.model)
			return
		}
		q.sql += " AND h.id=" + q.bind(id)
	} else {
		var ok bool
		p, ok = parsePage(w, r, 20, view.dateField())
		if !ok || !api.historyFilters(w, r, view, &q) {
			return
		}
		p.duplicateNext = view.model == "Payment"
		q.paginate(p)
	}
	rows, err := api.query(r.Context(), q.sql, q.args...)
	if err != nil {
		failure(w, err)
		return
	}
	for _, row := range rows {
		// Decimal text from PostgreSQL goes directly to a JSON number.
		if amount, ok := row["amount_major"].(string); ok {
			row["amount_major"] = json.Number(amount)
		}
	}
	if raw != "" {
		if len(rows) == 0 {
			notFound(w, view.model)
			return
		}
		respond(w, 200, map[string]any{"data": rows[0]})
		return
	}
	p.send(w, r, rows)
}

func (api catalog) historyFilters(w http.ResponseWriter, r *http.Request, v historyView, q *historyQuery) bool {
	query := r.URL.Query()
	get := func(key string) string { return strings.TrimSpace(query.Get(key)) }
	invalid := func(field string) bool {
		invalidField(w, field, "The selected "+strings.ReplaceAll(field, "_", " ")+" is invalid.")
		return false
	}
	if v.model == "Transaction" {
		scope := get("transaction_scope")
		if scope == "" {
			q.sql += " AND h.transaction_scope <> 'game'"
		} else {
			if !slices.Contains([]string{"cash", "game", "bonus", "adjustment"}, scope) {
				return invalid("transaction_scope")
			}
			q.sql += " AND h.transaction_scope=" + q.bind(scope)
		}
	}
	if kind := get("type"); kind != "" && (v.model == "Transaction" || v.model == "Payment") {
		if kind != "withdrawal" && kind != "deposit" {
			return invalid("type")
		}
		q.sql += " AND h.type=" + q.bind(kind)
	}
	if status := get("status"); status != "" {
		if v.statuses != nil && !slices.Contains(v.statuses, status) {
			return invalid("status")
		}
		key := q.bind(status)
		if v.model == "Payment" {
			q.sql += " AND (" + key + " IN (h.status,d.status,b.status))"
		} else {
			q.sql += " AND h.status=" + key
		}
	}
	tables := []string{"provider"}
	if v.model == "Transaction" {
		tables = []string{"wallet", "currency"}
	}
	if v.model == "Bet" {
		tables = []string{"provider", "currency", "game", "session"}
		if value := get("is_closed"); value != "" {
			if value != "0" && value != "1" {
				invalidField(w, "is_closed", "The is closed field must be true or false.")
				return false
			}
			q.sql += " AND h.is_closed=" + q.bind(value == "1")
		}
	}
	for _, name := range tables {
		field := name + "_id"
		if value := get(field); value != "" {
			id, err := strconv.ParseInt(value, 10, 64)
			if err != nil {
				invalidField(w, field, "The "+name+" id field must be an integer.")
				return false
			}
			table := map[string]string{"provider": "providers", "currency": "currencies", "wallet": "wallets", "game": "games", "session": "game_sessions"}[name]
			var found bool
			if err := api.db.QueryRow(r.Context(), "SELECT EXISTS(SELECT 1 FROM "+table+" WHERE id=$1)", id).Scan(&found); err != nil {
				failure(w, err)
				return false
			}
			if !found {
				return invalid(field)
			}
			q.sql += " AND h." + field + "=" + q.bind(id)
		}
	}
	const approval = "requires_manual_approval"
	if v.model == "WithdrawalRequest" && query.Has(approval) {
		value := get(approval)
		if value != "" && value != "1" && value != "0" {
			invalidField(w, approval, "The requires manual approval field must be true or false.")
			return false
		}
		q.sql += " AND h.requires_manual_approval=" + q.bind(value == "1")
	}
	if v.model != "DepositRequest" {
		for _, field := range []string{"from", "to"} {
			if raw := get(field); raw != "" {
				date, err := time.Parse(time.DateOnly, raw)
				if err != nil {
					invalidField(w, field, fmt.Sprintf("The %s field must be a valid date.", field))
					return false
				}
				if field == "from" {
					q.sql += " AND h." + v.dateField() + ">=" + q.bind(date)
				} else {
					q.sql += " AND h." + v.dateField() + "<=" + q.bind(date.Add(24*time.Hour-time.Second))
				}
			}
		}
	}
	return true
}
