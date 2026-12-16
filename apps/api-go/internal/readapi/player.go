package readapi

import (
	"net/http"
	"open-casino/api-go/internal/catalogsql"
	"strconv"
	"strings"
)

func (api catalog) playerBonuses(w http.ResponseWriter, r *http.Request, user identity) {
	api.userBonuses(w, r, user.ID)
}
func (api catalog) userBonuses(w http.ResponseWriter, r *http.Request, id int64) {
	rows, err := api.query(r.Context(), catalogsql.PlayerBonuses+" WHERE u.user_id=$1 ORDER BY u.id DESC", id)
	if err != nil {
		failure(w, err)
		return
	}
	respond(w, 200, map[string]any{"data": rows})
}

func (api catalog) paymentOptions(w http.ResponseWriter, r *http.Request, user identity) {
	raw := r.PathValue("wallet")
	id, err := strconv.ParseInt(raw, 10, 64)
	var wallets []map[string]any
	if err == nil {
		wallets, err = api.query(r.Context(), `SELECT w.id,w.currency_id,w.type,w.user_id=$2 AS owned,
  json_build_object('id',c.id,'code',c.code,'name',c.name) AS currency
  FROM wallets w JOIN currencies c ON c.id=w.currency_id WHERE w.id=$1`, id, user.ID)
		if err != nil {
			failure(w, err)
			return
		}
	}
	if len(wallets) == 0 {
		respond(w, 404, map[string]string{"message": `No query results for model [App\Models\Wallet] ` + raw})
		return
	}
	wallet := wallets[0]
	if wallet["owned"] != true {
		respond(w, 403, map[string]string{"message": ""})
		return
	}
	delete(wallet, "owned")
	direction := strings.TrimSpace(r.URL.Query().Get("direction"))
	switch direction {
	case "":
		invalidField(w, "direction", "The direction field is required.")
		return
	case "withdrawal":
		direction = "withdraw"
	case "deposit":
	default:
		invalidField(w, "direction", "The selected direction is invalid.")
		return
	}
	if wallet["type"] != "funds" {
		respond(w, 404, map[string]string{"message": ""})
		return
	}
	providers, err := api.query(r.Context(), `SELECT p.id,p.display_name,p.display_icon,coalesce(p.sort_order,0) AS sort_order,
 CASE WHEN $2='withdraw' THEN p.withdrawal_description ELSE p.deposit_description END AS description,
 CASE p.slug WHEN 'cpay' THEN 'crypto-wallet' WHEN 'dummy' THEN 'test-payment' END AS flow,
 json_agg(json_build_object('id',r.id,'currency_id',r.currency_id,'provider_currency_code',r.provider_currency_code,
 'network_code',r.network_code,'network_label',r.network_label,'direction',r.direction,'is_active',r.is_active)
 ORDER BY r.network_code,r.id) AS routes
 FROM providers p JOIN provider_currency_routes r ON r.provider_id=p.id
 WHERE p.type='payment' AND p.is_active AND p.slug IN ('cpay','dummy') AND p.display_name<>''
 AND r.currency_id=$1 AND r.is_active AND r.direction IN ('both',$2)
 GROUP BY p.id ORDER BY coalesce(p.sort_order,0),p.id`, wallet["currency_id"], direction)
	if err != nil {
		failure(w, err)
		return
	}
	respond(w, 200, map[string]any{"data": map[string]any{"wallet": wallet, "providers": providers}})
}
