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
	raw, err := json.Marshal(page)
	if err != nil {
		fail(w, err)
		return
	}
	// One write for the entire page and its audit event. Existing installations
	// without this setting are open until an administrator saves it.
	tag, err := s.main.Exec(r.Context(), `WITH saved AS (
 INSERT INTO settings ("group",name,payload,created_at,updated_at)
 VALUES ('site','maintenance',$1::json,now(),now())
 ON CONFLICT ("group",name) DO UPDATE SET payload=excluded.payload,updated_at=now()
 WHERE NOT settings.locked RETURNING payload)
 INSERT INTO events(event_id,event_type,user_id,timestamp,event_details,source,created_at,updated_at)
 SELECT gen_random_uuid(),'site.maintenance.updated',$2,now(),payload,'admin_settings',now(),now() FROM saved`, string(raw), actor.ID)
	if err != nil {
		fail(w, err)
		return
	}
	if tag.RowsAffected() == 0 {
		send(w, 409, fields{"message": "Setting is locked."})
		return
	}
	send(w, 200, fields{"data": page})
}
