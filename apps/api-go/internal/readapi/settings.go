package readapi

import (
	"encoding/json"
	"net/http"

	"open-casino/api-go/internal/catalogsql"
)

// Project only the fields exposed by the corresponding Laravel resource.
// In particular, never serialize a settings group or a provider config wholesale.
func (api catalog) registerSettings(mux *routeMux) {
	for path, sql := range map[string]string{
		"exchange-rates": catalogsql.LatestRates,
		"maintenance": `SELECT coalesce((SELECT payload FROM settings WHERE "group"='site' AND name='maintenance'),
   '{"mode":"open","headline":"","accent":"","message":"","footer":""}'::json)`,
		"lobby": `SELECT json_object_agg(name,payload) FROM settings WHERE "group"='lobby'
   AND name IN (` + favoriteSettings + `) HAVING count(*)=3`,
		"footer": `SELECT coalesce(json_agg(section ORDER BY section.sort_order,section.id),'[]'::json)
   FROM (` + catalogsql.FooterSections + `) section`,
		"general": `SELECT json_object_agg(name,payload) FROM settings WHERE "group"='general'
   AND name IN ('name','horizontal_logo_url','square_logo_url') HAVING count(*)=3`,
		"security": `SELECT json_object_agg(name,payload) FROM settings WHERE "group"='security'
   AND name IN ('registration_flow','require_player_email_verification') HAVING count(*)=2`,
		"withdrawals": catalogsql.WithdrawalSettings,
	} {
		mux.HandleFunc("GET /api/admin/settings/"+path, api.protected(true, func(w http.ResponseWriter, r *http.Request, _ identity) {
			var data json.RawMessage
			if err := api.db.QueryRow(r.Context(), sql).Scan(&data); err != nil {
				failure(w, err)
				return
			}
			respond(w, 200, map[string]any{"data": data})
		}))
	}
}
