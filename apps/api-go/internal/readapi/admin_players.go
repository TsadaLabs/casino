package readapi

import (
	"errors"
	"net/http"
	"strconv"
	"strings"
	"time"
	"unicode/utf8"

	"github.com/jackc/pgx/v5"
)

const adminPlayerSQL = `SELECT u.id,u.email,u.phone,u.username,u.role,u.selected_wallet_id,
 to_char(u.phone_verified_at,` + historyDate + `) AS phone_verified_at,to_char(u.terms_accepted_at,` + historyDate + `) AS terms_accepted_at,
 to_char(u.created_at,` + historyDate + `) AS created_at,to_char(u.updated_at,` + historyDate + `) AS updated_at,
 CASE WHEN c.id IS NOT NULL THEN json_build_object('id',c.id,'code',c.code,'name',c.name) END AS country,
 coalesce((SELECT json_agg(json_build_object('id',t.id,'code',t.code,'name',t.name) ORDER BY a.id)
 FROM user_tags a JOIN tags t ON t.id=a.tag_id WHERE a.user_id=u.id AND a.removed_at IS NULL AND t.deleted_at IS NULL),'[]'::json) AS tags
 FROM users u LEFT JOIN countries c ON c.id=u.country_id WHERE u.role='player'`

func (api catalog) registerPlayerAdmin(mux *routeMux) {
	const base = "GET /api/admin/players"
	mux.HandleFunc(base, api.protected(true, api.adminPlayers))
	for _, path := range []string{"", "/wallets", "/bonuses", "/wallets/{wallet}/ledger-entries"} {
		mux.HandleFunc(base+"/{id}"+path, api.protected(true, func(w http.ResponseWriter, r *http.Request, actor identity) {
			raw := r.PathValue("id")
			id, err := strconv.ParseInt(raw, 10, 64)
			var role string
			if err == nil {
				err = api.db.QueryRow(r.Context(), "SELECT role FROM users WHERE id=$1", id).Scan(&role)
			} else {
				err = pgx.ErrNoRows
			}
			if errors.Is(err, pgx.ErrNoRows) {
				respond(w, 404, map[string]string{"message": `No query results for model [App\Models\User] ` + raw})
				return
			}
			if err != nil {
				failure(w, err)
				return
			}
			if role != "player" {
				respond(w, 404, map[string]string{"message": ""})
				return
			}
			switch path {
			case "":
				rows, err := api.query(r.Context(), adminPlayerSQL+" AND u.id=$1", id)
				if err != nil {
					failure(w, err)
					return
				}
				if len(rows) == 0 {
					respond(w, 404, map[string]string{"message": ""})
					return
				}
				respond(w, 200, map[string]any{"data": rows[0]})
			case "/wallets":
				// WalletResource looks at the viewer's selected wallet.
				api.walletList(w, r, id, actor.ID)
			case "/bonuses":
				api.userBonuses(w, r, id)
			default:
				api.adminLedger(w, r, id)
			}
		}))
	}
}

func (api catalog) adminPlayers(w http.ResponseWriter, r *http.Request, _ identity) {
	p, ok := parsePage(w, r, 20, "id")
	if !ok {
		return
	}
	query := r.URL.Query()
	var tag *int64
	if raw := strings.TrimSpace(query.Get("tag_id")); raw != "" {
		id, err := strconv.ParseInt(raw, 10, 64)
		if err != nil {
			invalidField(w, "tag_id", "The tag id field must be an integer.")
			return
		}
		var found bool
		if err = api.db.QueryRow(r.Context(), "SELECT EXISTS(SELECT 1 FROM tags WHERE id=$1)", id).Scan(&found); err != nil {
			failure(w, err)
			return
		}
		if !found {
			invalidField(w, "tag_id", "The selected tag id is invalid.")
			return
		}
		tag = &id
	}
	code := strings.TrimSpace(query.Get("tag_code"))
	if utf8.RuneCountInString(code) > 191 {
		invalidField(w, "tag_code", "The tag code field must not be greater than 191 characters.")
		return
	}
	const match = `SELECT 1 FROM user_tags a JOIN tags t ON t.id=a.tag_id WHERE a.user_id=u.id AND a.removed_at IS NULL AND t.deleted_at IS NULL AND `
	api.list(w, r, p, adminPlayerSQL+" AND ($3::bigint IS NULL OR EXISTS("+match+"t.id=$3)) AND ($4::text='' OR EXISTS("+match+"t.code=$4))", "u.id", tag, code)
}

func (api catalog) adminLedger(w http.ResponseWriter, r *http.Request, player int64) {
	raw := r.PathValue("wallet")
	wallet, err := strconv.ParseInt(raw, 10, 64)
	var owned bool
	if err == nil {
		err = api.db.QueryRow(r.Context(), "SELECT user_id=$1 FROM wallets WHERE id=$2", player, wallet).Scan(&owned)
	} else {
		err = pgx.ErrNoRows
	}
	if errors.Is(err, pgx.ErrNoRows) {
		respond(w, 404, map[string]string{"message": `No query results for model [App\Models\Wallet] ` + raw})
		return
	}
	if err != nil {
		failure(w, err)
		return
	}
	if !owned {
		respond(w, 404, map[string]string{"message": ""})
		return
	}
	p, ok := parsePage(w, r, 20, "id")
	if !ok {
		return
	}
	q := historyQuery{sql: `SELECT e.id,e.wallet_id,e.transaction_id,e.user_bonus_id,e.direction,e.entry_type,e.reference_type,e.reference_id,
 e.amount_minor,e.balance_before_minor,e.balance_after_minor,e.currency_id,e.meta,
 json_build_object('id',c.id,'code',c.code,'name',c.name,'symbol',c.symbol,'precision',c.precision) AS currency,
 to_char(e.created_at,` + historyDate + `) AS created_at,to_char(e.updated_at,` + historyDate + `) AS updated_at
 FROM ledger_entries e JOIN currencies c ON c.id=e.currency_id JOIN wallets w ON w.id=e.wallet_id
 WHERE e.wallet_id=$1 AND w.user_id=$2`, args: []any{wallet, player}}
	query := r.URL.Query()
	if dir := strings.TrimSpace(query.Get("direction")); dir != "" {
		if dir != "credit" && dir != "debit" {
			invalidField(w, "direction", "The selected direction is invalid.")
			return
		}
		q.sql += " AND e.direction=" + q.bind(dir)
	}
	var from time.Time
	for _, key := range []string{"from", "to"} {
		raw := strings.TrimSpace(query.Get(key))
		if raw == "" {
			continue
		}
		day, err := time.Parse(time.DateOnly, raw)
		if err != nil {
			invalidField(w, key, "The "+key+" field must be a valid date.")
			return
		}
		if key == "from" {
			from = day
			q.sql += " AND e.created_at>=" + q.bind(day)
		} else {
			if day.Before(from) {
				invalidField(w, "to", "The to field must be a date after or equal to from.")
				return
			}
			q.sql += " AND e.created_at<=" + q.bind(day.Add(24*time.Hour-time.Second))
		}
	}
	dir, op := " DESC", "<"
	if p.backwards {
		dir, op = " ASC", ">"
	}
	if p.id != nil {
		q.sql += " AND e.id" + op + q.bind(p.id)
	}
	q.sql += " ORDER BY e.id" + dir + " LIMIT " + q.bind(p.size+1)
	rows, err := api.query(r.Context(), q.sql, q.args...)
	if err != nil {
		failure(w, err)
		return
	}
	p.send(w, r, rows)
}
