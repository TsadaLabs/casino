package commands

import (
	"encoding/json"
	"net/http"
	"strings"
	"unicode/utf8"
)

// The operator's deployment lock is independent of the player-facing notice.
func (s apiService) saveMaintenance(w http.ResponseWriter, r *http.Request) {
	actor, ok := s.adminActor(w, r)
	if !ok {
		return
	}
	in, ok := catalogInput(w, r)
	if !ok {
		return
	}
	mode, _ := in["mode"].(string)
	if mode != "open" && mode != "coming_soon" && mode != "maintenance" {
		invalid(w, "mode", "Choose a site status.")
		return
	}
	page := fields{"mode": mode}
	for key, limit := range map[string]int{"headline": 80, "accent": 80, "message": 320, "footer": 160} {
		value, valid := in[key].(string)
		value = strings.TrimSpace(value)
		if (!valid && in[key] != nil) || utf8.RuneCountInString(value) > limit || strings.ContainsRune(value, 0) {
			invalid(w, key, "Enter valid plain text within the character limit.")
			return
		}
		page[key] = value
	}
	s.saveSiteSetting(w, r, actor.ID, "maintenance", page)
}

func (s apiService) saveSiteSetting(w http.ResponseWriter, r *http.Request, admin int64, name string, value fields) {
	raw, err := json.Marshal(value)
	if err != nil {
		fail(w, err)
		return
	}
	// A locked setting must change neither the site nor its audit history.
	tag, err := s.main.Exec(r.Context(), `WITH saved AS (
 INSERT INTO settings ("group",name,payload,created_at,updated_at)
 VALUES ('site',$3,$1::json,now(),now())
 ON CONFLICT ("group",name) DO UPDATE SET payload=excluded.payload,updated_at=now()
 WHERE NOT settings.locked RETURNING payload)
 INSERT INTO events(event_id,event_type,user_id,timestamp,event_details,source,created_at,updated_at)
 SELECT gen_random_uuid(),$4,$2,now(),payload,'admin_settings',now(),now() FROM saved`, string(raw), admin, name, "site."+name+".updated")
	if err != nil {
		fail(w, err)
		return
	}
	if tag.RowsAffected() == 0 {
		send(w, 409, fields{"message": "Setting is locked."})
		return
	}
	send(w, 200, fields{"data": value})
}
