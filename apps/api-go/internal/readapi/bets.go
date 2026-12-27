package readapi

import (
	"net/http"
	"slices"
	"strconv"
	"strings"

	"github.com/jackc/pgx/v5"
)

const betsSQL = historyID + `h.provider_id,p.slug AS provider,h.currency_id,upper(coalesce(c.code,'')) AS currency_code,
 h.game_id,h.session_id,h.status,h.is_closed,h.close_reason,h.bet_minor,h.payout_minor,
 round((h.bet_minor::text||'e-'||s.scale)::numeric,s.scale)::text AS bet,
 round((h.payout_minor::text||'e-'||s.scale)::numeric,s.scale)::text AS payout,
 to_char(h.started_at,` + historyDate + `) AS started_at,to_char(h.last_transaction_at,` + historyDate + `) AS last_transaction_at,
 to_char(h.closed_at,` + historyDate + `) AS closed_at,to_char(h.updated_at,` + historyDate + `) AS updated_at
 FROM bets h LEFT JOIN currencies c ON c.id=h.currency_id LEFT JOIN providers p ON p.id=h.provider_id
 CROSS JOIN LATERAL (SELECT least(12,greatest(0,coalesce(c.precision,2)))::integer AS scale) s`

const betTransactionsSQL = historyID + `h.action,h.provider_transaction_id,h.bet_transaction_id,h.transaction_type,
 h.status,h.amount_minor,h.raw_amount,h.player_id,h.currency_code,h.game_uuid,h.session_id,h.round_id,
 to_char(h.processed_at,` + historyDate + `) AS processed_at,to_char(h.updated_at,` + historyDate + `) AS updated_at
 FROM slotegrator_transactions h WHERE h.bet_id=$1`

func (api catalog) betDetail(w http.ResponseWriter, r *http.Request, user identity) {
	raw := r.PathValue("bet")
	id, err := strconv.ParseInt(raw, 10, 64)
	var bets []map[string]any
	if err == nil {
		bets, err = api.query(r.Context(), betsSQL+" WHERE h.id=$1 AND h.player_id=$2", id, user.ID)
		if err != nil {
			failure(w, err)
			return
		}
	}
	if len(bets) == 0 {
		var exists bool
		if err == nil {
			err = api.db.QueryRow(r.Context(), "SELECT EXISTS(SELECT 1 FROM bets WHERE id=$1)", id).Scan(&exists)
			if err != nil {
				failure(w, err)
				return
			}
		}
		message := ""
		if !exists {
			message = `No query results for model [App\Models\Bet] ` + raw
		}
		respond(w, 404, map[string]string{"message": message})
		return
	}
	api.sendBet(w, r, bets[0], historyQuery{betTransactionsSQL + " AND h.player_id=$2", []any{id, strconv.FormatInt(user.ID, 10)}})
}

func (api catalog) sendBet(w http.ResponseWriter, r *http.Request, bet map[string]any, q historyQuery) {
	p, ok := parseNamedPage(w, r, 50, "created_at", "transactions_", 200)
	if !ok {
		return
	}
	db := api.slots
	var rgs bool
	if err := api.db.QueryRow(r.Context(), "SELECT EXISTS(SELECT FROM igsp_receipts WHERE bet_id=$1)", q.args[0]).Scan(&rgs); err != nil {
		failure(w, err)
		return
	}
	if rgs {
		db = api.db
		q.sql = historyID + `h.action,h.external_id AS provider_transaction_id,h.original AS bet_transaction_id,h.request->>'type' AS transaction_type,
 'processed' AS status,h.amount_minor,h.request->>'amount' AS raw_amount,b.player_id::text AS player_id,h.request->>'currency' AS currency_code,
 h.request->>'game_id' AS game_uuid,h.session_id::text,h.round_id,
 to_char(h.created_at,` + historyDate + `) AS processed_at,to_char(h.created_at,` + historyDate + `) AS updated_at
 FROM igsp_receipts h JOIN bets b ON b.id=h.bet_id WHERE h.bet_id=$1`
		if len(q.args) > 1 {
			q.sql += " AND b.player_id::text=$2"
		}
	}
	q.paginate(p)
	rows, err := db.Query(r.Context(), q.sql, q.args...)
	if err != nil {
		failure(w, err)
		return
	}
	items, err := pgx.CollectRows(rows, pgx.RowToMap)
	if err != nil {
		failure(w, err)
		return
	}
	if len(items) > p.size {
		items = items[:p.size]
	}
	if p.backwards {
		slices.Reverse(items)
	}
	respond(w, 200, map[string]any{"bet": bet, "transactions": items})
}

func betView(sql string) historyView {
	return historyView{sql, "Bet", []string{"open", "closed", "pending_resolution", "inconsistent"}}
}

const adminBetSQL = historyID + `h.provider_id,h.player_id,h.currency_id,h.game_id,h.session_id,h.status,h.is_closed,
 h.close_reason,h.bet_minor,h.payout_minor,h.has_final_flag,h.meta,
 to_char(h.started_at,` + historyDate + `) AS started_at,to_char(h.last_transaction_at,` + historyDate + `) AS last_transaction_at,
 to_char(h.closed_at,` + historyDate + `) AS closed_at,to_char(h.updated_at,` + historyDate + `) AS updated_at FROM bets h`

func (api catalog) adminBetDetail(w http.ResponseWriter, r *http.Request, _ identity) {
	raw := r.PathValue("bet")
	id, err := strconv.ParseInt(raw, 10, 64)
	var rows []map[string]any
	if err == nil {
		rows, err = api.query(r.Context(), adminBetSQL+" WHERE h.id=$1", id)
		if err != nil {
			failure(w, err)
			return
		}
	}
	if len(rows) == 0 {
		respond(w, 404, map[string]string{"message": `No query results for model [App\Models\Bet] ` + raw})
		return
	}
	api.sendBet(w, r, rows[0], historyQuery{betTransactionsSQL, []any{id}})
}

func (api catalog) adminBets(w http.ResponseWriter, r *http.Request, _ identity) {
	view := betView(adminBetSQL)
	p, ok := parsePage(w, r, 20, view.dateField())
	q := historyQuery{sql: view.sql + " WHERE true"}
	if !ok || !api.historyFilters(w, r, view, &q) {
		return
	}
	query := r.URL.Query()
	for _, filter := range []struct{ key, expr string }{
		{"player_id", "player_id="}, {"min_bet_minor", "bet_minor>="}, {"max_bet_minor", "bet_minor<="},
		{"min_payout_minor", "payout_minor>="}, {"max_payout_minor", "payout_minor<="},
	} {
		raw := strings.TrimSpace(query.Get(filter.key))
		if raw == "" {
			continue
		}
		v, err := strconv.ParseInt(raw, 10, 64)
		if err != nil {
			invalidField(w, filter.key, "The "+strings.ReplaceAll(filter.key, "_", " ")+" field must be an integer.")
			return
		}
		if filter.key == "player_id" {
			var exists bool
			if err = api.db.QueryRow(r.Context(), "SELECT EXISTS(SELECT 1 FROM users WHERE id=$1)", v).Scan(&exists); err != nil {
				failure(w, err)
				return
			}
			if !exists {
				invalidField(w, filter.key, "The selected player id is invalid.")
				return
			}
		}
		q.sql += " AND h." + filter.expr + q.bind(v)
	}
	q.paginate(p)
	rows, err := api.query(r.Context(), q.sql, q.args...)
	if err != nil {
		failure(w, err)
		return
	}
	p.send(w, r, rows)
}
