package readapi

import (
	"net/http"
	"slices"
	"strconv"
	"strings"
	"time"
	"unicode/utf8"
)

const adminUser = ` CASE WHEN u.id IS NOT NULL THEN json_build_object('id',u.id,'email',u.email) END AS "user"`
const adminTransaction = historyID + ` h.user_id,h.wallet_id,h.currency_id,h.transaction_scope,h.type,h.status,h.amount,h.idempotency_key,h.meta,
 to_char(h.updated_at,` + historyDate + `) AS updated_at,` + adminUser + `,
 CASE WHEN w.id IS NOT NULL THEN json_build_object('id',w.id,'user_id',w.user_id,'currency_id',w.currency_id,'type',w.type,'balance_minor',w.balance_minor) END AS wallet,
 CASE WHEN c.id IS NOT NULL THEN json_build_object('id',c.id,'code',c.code,'name',c.name,'symbol',c.symbol) END AS currency,
 (SELECT json_build_object('id',e.id,'wallet_id',e.wallet_id,'transaction_id',e.transaction_id,'direction',e.direction,'amount_minor',e.amount_minor,
 'balance_before_minor',e.balance_before_minor,'balance_after_minor',e.balance_after_minor,'currency_id',e.currency_id,'meta',e.meta,
 'created_at',to_char(e.created_at,` + historyDate + `),'updated_at',to_char(e.updated_at,` + historyDate + `))
 FROM ledger_entries e WHERE e.transaction_id=h.id ORDER BY e.id LIMIT 1) AS ledger_entry
 FROM transactions h LEFT JOIN users u ON u.id=h.user_id LEFT JOIN currencies c ON c.id=h.currency_id LEFT JOIN wallets w ON w.id=h.wallet_id`

const adminWithdrawal = historyID + ` h.user_id,h.wallet_id,h.currency_id,h.provider_id,h.provider_currency_route_id,h.transaction_id,h.payment_id,
 h.status,to_json(trim_scale((h.amount_minor::text||'e-'||coalesce(c.precision,0))::numeric)) AS amount_major,h.idempotency_key,
 h.requires_manual_approval,h.requested_to,h.requested_comment,h.approved_by,h.rejected_by,h.rejection_reason,
 CASE WHEN jsonb_typeof(h.meta::jsonb)='object' THEN (h.meta::jsonb-'approval_decision')::json ELSE h.meta END AS meta,
 to_char(h.approved_at,` + historyDate + `) AS approved_at,to_char(h.rejected_at,` + historyDate + `) AS rejected_at,
 to_char(h.processed_at,` + historyDate + `) AS processed_at,to_char(h.updated_at,` + historyDate + `) AS updated_at,` + adminUser + `,
 CASE WHEN w.id IS NOT NULL THEN json_build_object('id',w.id,'type',w.type,'balance_minor',w.balance_minor) END AS wallet,
 CASE WHEN c.id IS NOT NULL THEN json_build_object('id',c.id,'code',c.code,'name',c.name,'symbol',c.symbol,'precision',c.precision) END AS currency,
 CASE WHEN p.id IS NOT NULL THEN json_build_object('id',p.id,'name',p.name,'slug',p.slug) END AS provider,
 CASE WHEN a.id IS NOT NULL THEN json_build_object('id',a.id,'status',a.status,'provider_payment_id',a.provider_payment_id,'provider_transaction_id',a.provider_transaction_id) END AS payment,
 CASE WHEN t.id IS NOT NULL THEN json_build_object('id',t.id,'status',t.status,'type',t.type,'amount',t.amount) END AS transaction
 FROM withdrawal_requests h LEFT JOIN users u ON u.id=h.user_id LEFT JOIN currencies c ON c.id=h.currency_id LEFT JOIN wallets w ON w.id=h.wallet_id
 LEFT JOIN providers p ON p.id=h.provider_id LEFT JOIN payments a ON a.id=h.payment_id LEFT JOIN transactions t ON t.id=h.transaction_id`

func (api catalog) registerAdminFinance(mux *routeMux) {
	for _, view := range []struct {
		route, model, sql string
		refs              []string
		filters           map[string][]string
	}{
		{"transactions", "Transaction", adminTransaction, []string{"user_id", "wallet_id", "currency_id"}, map[string][]string{
			"transaction_scope_options": {"cash", "game", "bonus", "adjustment"},
			"type_options":              {"deposit", "withdrawal", "bonus_issue", "bonus_release", "bonus_forfeit", "bonus_expire"},
			"status_options":            {"pending", "confirmed", "failed"},
		}},
		{"withdrawal-requests", "WithdrawalRequest", adminWithdrawal, []string{"provider_id", "user_id"}, map[string][]string{
			"status_options": {"pending_approval", "approved_auto", "approved_manual", "rejected", "processing", "confirmed", "failed"},
		}},
	} {
		path := "GET /api/admin/" + view.route
		mux.HandleFunc(path+"/{id}", api.adminDetail(view.model, view.sql+" WHERE h.id=$1"))
		mux.HandleFunc(path, api.protected(true, func(w http.ResponseWriter, r *http.Request, _ identity) {
			p, ok := parsePage(w, r, 20, "created_at")
			if !ok {
				return
			}
			p.filters = view.filters
			p.duplicateNext, p.duplicatePrev = true, true
			q := historyQuery{sql: view.sql + " WHERE true"}
			query := r.URL.Query()
			get := func(key string) string { return strings.TrimSpace(query.Get(key)) }
			for _, key := range []string{"transaction_scope", "type", "status"} {
				options := p.filters[key+"_options"]
				v := get(key)
				if options == nil || v == "" {
					continue
				}
				if !slices.Contains(options, v) {
					invalidField(w, key, "The selected "+strings.ReplaceAll(key, "_", " ")+" is invalid.")
					return
				}
				q.sql += " AND h." + key + "=" + q.bind(v)
			}
			if !api.adminReferenceFilters(w, r, &q, view.refs) {
				return
			}
			if view.model == "Transaction" {
				search := get("search")
				if utf8.RuneCountInString(search) > 255 {
					invalidField(w, "search", "The search field must not be greater than 255 characters.")
					return
				}
				q.adminSearch(search, "h.idempotency_key", "h.id h.user_id h.wallet_id")
			} else if query.Has("requires_manual_approval") {
				v := get("requires_manual_approval")
				if v != "" && v != "1" && v != "0" {
					invalidField(w, "requires_manual_approval", "The requires manual approval field must be true or false.")
					return
				}
				q.sql += " AND h.requires_manual_approval=" + q.bind(v == "1")
			}
			for _, key := range []string{"from", "to"} {
				v := get(key)
				if v == "" {
					continue
				}
				d, err := time.Parse(time.DateOnly, v)
				if err != nil {
					invalidField(w, key, "The "+key+" field must be a valid date.")
					return
				}
				if key == "from" {
					q.sql += " AND h.created_at>=" + q.bind(d)
				} else {
					q.sql += " AND h.created_at<=" + q.bind(d.Add(24*time.Hour-time.Second))
				}
			}
			q.paginate(p)
			rows, err := api.query(r.Context(), q.sql, q.args...)
			if err != nil {
				failure(w, err)
				return
			}
			p.send(w, r, rows)
		}))
	}
}

func (api catalog) adminReferenceFilters(w http.ResponseWriter, r *http.Request, q *historyQuery, refs []string) bool {
	query := r.URL.Query()
	for _, key := range refs {
		v := strings.TrimSpace(query.Get(key))
		if v == "" {
			continue
		}
		n, err := strconv.ParseInt(v, 10, 64)
		label := strings.ReplaceAll(key, "_", " ")
		if err != nil {
			invalidField(w, key, "The "+label+" field must be an integer.")
			return false
		}
		table := map[string]string{"user_id": "users", "wallet_id": "wallets", "currency_id": "currencies", "provider_id": "providers"}[key]
		var exists bool
		if err = api.db.QueryRow(r.Context(), "SELECT EXISTS(SELECT 1 FROM "+table+" WHERE id=$1)", n).Scan(&exists); err != nil {
			failure(w, err)
			return false
		}
		if !exists {
			invalidField(w, key, "The selected "+label+" is invalid.")
			return false
		}
		q.sql += " AND h." + key + "=" + q.bind(n)
	}

	return true
}
