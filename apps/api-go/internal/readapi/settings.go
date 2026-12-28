package readapi

import (
	"encoding/json"
	"net/http"

	"open-casino/api-go/internal/catalogsql"
)

// The built-in palettes are also the reset values in the dashboard.
const defaultAppearance = `'{
 "mode":"auto","allow_switch":true,
 "dark":{"background":"#020617","surface":"#0f172a","raised":"#1e293b","border":"#334155","text":"#f1f5f9","muted":"#94a3b8","accent":"#10b981","on_accent":"#020617","link":"#6ee7b7"},
 "light":{"background":"#f1f5f9","surface":"#ffffff","raised":"#e2e8f0","border":"#cbd5e1","text":"#0f172a","muted":"#475569","accent":"#047857","on_accent":"#ffffff","link":"#065f46"}
}'::json`
const savedAppearance = `(SELECT payload FROM settings WHERE "group"='site' AND name='appearance')`

// Project only the fields exposed by the corresponding Laravel resource.
// In particular, never serialize a settings group or a provider config wholesale.
func (api catalog) registerSettings(mux *routeMux) {
	for path, sql := range map[string]string{
		"appearance":     `SELECT json_build_object('current',` + savedAppearance + `,'defaults',` + defaultAppearance + `)`,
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
