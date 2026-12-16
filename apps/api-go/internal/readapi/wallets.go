package readapi

import (
	"errors"
	"net/http"
	"strconv"
	"time"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/catalogsql"
)

const currencyFields = catalogsql.CurrencyFields

func (api catalog) playerCurrencies(w http.ResponseWriter, r *http.Request, _ identity) {
	rows, err := api.query(r.Context(), "SELECT "+currencyFields+" FROM currencies c WHERE is_enabled ORDER BY is_default DESC,sort_order,id")
	if err != nil {
		failure(w, err)
		return
	}
	respond(w, 200, map[string]any{"data": rows})
}

func (api catalog) wallets(w http.ResponseWriter, r *http.Request, user identity) {
	api.walletList(w, r, user.ID, user.ID)
}

func (api catalog) walletList(w http.ResponseWriter, r *http.Request, owner, viewer int64) {
	rows, err := api.query(r.Context(), catalogsql.WalletList, owner, viewer)
	if err != nil {
		failure(w, err)
		return
	}
	respond(w, 200, map[string]any{"data": rows})
}

func (api catalog) ownedBalance(w http.ResponseWriter, r *http.Request, user identity) (int64, int64, bool) {
	raw := r.PathValue("wallet")
	id, err := strconv.ParseInt(raw, 10, 64)
	var minor *int64
	if err == nil {
		// Resolve only the authenticated user's balance, never another wallet's value.
		err = api.db.QueryRow(r.Context(), `SELECT CASE WHEN user_id=$1 THEN balance_minor END
     FROM wallets WHERE id=$2`, user.ID, id).Scan(&minor)
	} else {
		err = pgx.ErrNoRows
	}
	if errors.Is(err, pgx.ErrNoRows) {
		respond(w, 404, map[string]string{"message": `No query results for model [App\Models\Wallet] ` + raw})
		return 0, 0, false
	}
	if err != nil {
		failure(w, err)
		return 0, 0, false
	}
	if minor == nil {
		respond(w, 404, map[string]string{"message": "Wallet not found.", "code": "WALLET_NOT_FOUND"})
		return 0, 0, false
	}
	return id, *minor, true
}

func (api catalog) balance(w http.ResponseWriter, r *http.Request, user identity) {
	id, minor, ok := api.ownedBalance(w, r, user)
	if ok {
		respond(w, 200, map[string]any{"data": map[string]any{"wallet_id": id, "balance_minor": minor}})
	}
}

func invalidField(w http.ResponseWriter, key, message string) {
	respond(w, 422, map[string]any{"message": message, "errors": map[string][]string{key: {message}}})
}

func (api catalog) statement(w http.ResponseWriter, r *http.Request, user identity) {
	id, _, ok := api.ownedBalance(w, r, user)
	if !ok {
		return
	}
	query := r.URL.Query()
	limit := int64(20)
	var cursor *int64
	var from, to *time.Time
	for _, field := range []string{"from", "to"} {
		if raw := query.Get(field); raw != "" {
			value, err := time.Parse(time.DateOnly, raw)
			if err != nil {
				value, err = time.Parse(time.RFC3339, raw)
			}
			if err != nil {
				invalidField(w, field, "The "+field+" field must be a valid date.")
				return
			}
			if field == "from" {
				from = &value
			} else {
				to = &value
			}
		}
	}
	if from != nil && to != nil && to.Before(*from) {
		invalidField(w, "to", "The to field must be a date after or equal to from.")
		return
	}
	for _, field := range []string{"limit", "cursor"} {
		if raw := query.Get(field); raw != "" {
			value, err := strconv.ParseInt(raw, 10, 64)
			if err != nil {
				invalidField(w, field, "The "+field+" field must be an integer.")
				return
			}
			if value < 1 {
				invalidField(w, field, "The "+field+" field must be at least 1.")
				return
			}
			if field == "cursor" {
				cursor = &value
			} else {
				limit = value
			}
		}
	}
	if limit > 100 {
		invalidField(w, "limit", "The limit field must not be greater than 100.")
		return
	}
	rows, err := api.query(r.Context(), `SELECT e.id,e.wallet_id,e.transaction_id,e.direction,e.amount_minor,
    e.balance_before_minor,e.balance_after_minor,e.currency_id,e.meta,
    to_char(e.created_at,'YYYY-MM-DD"T"HH24:MI:SS.US"Z"') AS created_at
    FROM ledger_entries e JOIN wallets w ON w.id=e.wallet_id
    WHERE w.user_id=$1 AND w.id=$2 AND ($3::bigint IS NULL OR e.id<$3)
      AND ($4::timestamp IS NULL OR e.created_at>=$4)
      AND ($5::timestamp IS NULL OR e.created_at<=$5)
    ORDER BY e.id DESC LIMIT $6`, user.ID, id, cursor, from, to, limit)
	if err != nil {
		failure(w, err)
		return
	}
	var next any
	if len(rows) == int(limit) {
		next = rows[len(rows)-1]["id"]
	}
	respond(w, 200, map[string]any{"data": rows, "meta": map[string]any{"next_cursor": next}})
}
