package commands

import (
	"context"
	"encoding/json"
	"errors"
	"math"
	"net/http"
	"os"
	"strings"
	"unicode/utf8"

	"github.com/jackc/pgx/v5"
)

func (s apiService) editSettings(w http.ResponseWriter, r *http.Request) {
	actor, ok := s.adminActor(w, r)
	if !ok {
		return
	}
	input := fields{}
	if r.Method == http.MethodPut {
		raw, err := readJSON(w, r)
		if err != nil || (string(raw) != "[]" && json.Unmarshal(raw, &input) != nil) || input == nil {
			send(w, 422, fields{"message": "Invalid request."})
			return
		}
	}
	group := "general"
	keys := []string{"name", "horizontal_logo_url", "square_logo_url"}
	patch := fields{}
	if strings.HasSuffix(r.URL.Path, "/email-sender") {
		group = "mail_sender"
		keys = []string{"domain", "local_part", "display_name"}
		if r.Method == http.MethodPut {
			patch, ok = validateSender(w, input)
			if !ok {
				return
			}
		}
	} else if strings.HasSuffix(r.URL.Path, "/lobby") {
		group = "lobby"
		keys = []string{"favorites_enabled", "favorites_order", "favorites_games_limit"}
		enabled, valid := input["favorites_enabled"].(bool)
		if !valid {
			invalid(w, "favorites_enabled", "Choose whether to show Favorites.")
			return
		}
		patch["favorites_enabled"] = enabled
		for _, setting := range []struct {
			key     string
			max     float64
			message string
		}{
			{"favorites_order", 100, "Position must be a whole number from 1 to 100."},
			{"favorites_games_limit", 20, "Game limit must be a whole number from 1 to 20."},
		} {
			n, valid := input[setting.key].(float64)
			if !valid || n < 1 || n > setting.max || n != math.Trunc(n) {
				invalid(w, setting.key, setting.message)
				return
			}
			patch[setting.key] = int(n)
		}
	} else if strings.HasSuffix(r.URL.Path, "/security") {
		group = "security"
		keys = []string{"registration_flow", "require_player_email_verification"}
		flow, _ := input[keys[0]].(string)
		flow = strings.TrimSpace(flow)
		if flow == "" {
			invalid(w, keys[0], "The registration flow field is required.")
			return
		}
		if flow != "email" && flow != "phone" {
			invalid(w, keys[0], "The selected registration flow is invalid.")
			return
		}
		patch[keys[0]] = flow
		if value, set := input[keys[1]]; set {
			switch value {
			case true, float64(1), "1":
				patch[keys[1]] = true
			case false, float64(0), "0":
				patch[keys[1]] = false
			default:
				invalid(w, keys[1], "The require player email verification field must be true or false.")
				return
			}
		}
	} else {
		// Both optional logo keys are replaced, even if only one was submitted.
		for _, key := range keys[1:] {
			patch[key] = nil
			if input[key] == nil {
				continue
			}
			text, valid := input[key].(string)
			text = strings.TrimSpace(text)
			label := "The " + strings.ReplaceAll(key, "_", " ") + " field "
			if !valid {
				invalid(w, key, label+"must be a string.")
				return
			}
			if utf8.RuneCountInString(text) > 2048 {
				invalid(w, key, label+"must not be greater than 2048 characters.")
				return
			}
			if text != "" {
				patch[key] = text
			}
		}
	}
	ctx := r.Context()
	var result fields
	err := pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
		if group == "mail_sender" {
			if err := ensureSender(ctx, tx, os.Getenv("MAIL_FROM_NAME")); err != nil {
				return err
			}
		}
		rows, err := tx.Query(ctx, `SELECT name,payload,locked FROM settings
    WHERE "group"=$1 AND name=ANY($2::text[]) ORDER BY name FOR UPDATE`, group, keys)
		if err != nil {
			return err
		}
		defer rows.Close()
		before := fields{}
		result = fields{}
		for rows.Next() {
			var key string
			var value any
			var locked bool
			if err = rows.Scan(&key, &value, &locked); err != nil {
				return err
			}
			before[key] = value
			result[key] = value
			if replacement, ok := patch[key]; ok {
				if locked {
					return &catalogError{409, fields{"message": "Setting is locked."}}
				}
				result[key] = replacement
			}
		}
		if err = rows.Err(); err != nil {
			return err
		}
		if len(before) != len(keys) {
			return errors.New("incomplete settings")
		}
		if len(patch) == 0 {
			return nil
		}
		data, err := json.Marshal(patch)
		if err != nil {
			return err
		}
		_, err = tx.Exec(ctx, `UPDATE settings AS s SET payload=change.value,updated_at=now()
    FROM json_each($2::json) AS change WHERE s."group"=$1 AND s.name=change.key AND NOT s.locked`, group, string(data))
		if err != nil || group != "security" {
			return err
		}
		return recordSettingsChange(ctx, tx, actor.ID, before, result)
	})
	var conflict *catalogError
	if errors.As(err, &conflict) {
		send(w, conflict.status, conflict.body)
		return
	}
	if err != nil {
		fail(w, err)
		return
	}
	if group == "mail_sender" {
		effectiveSender(result, os.Getenv("MAIL_FROM_ADDRESS"))
	}
	send(w, 200, fields{"data": result})
}

func recordSettingsChange(ctx context.Context, tx pgx.Tx, admin int64, before, after fields) error {
	details := fields{}
	for key, value := range before {
		details["previous_"+key] = value
		details[key] = after[key]
	}
	payload, err := json.Marshal(details)
	if err != nil {
		return err
	}
	_, err = tx.Exec(ctx, `WITH audit AS (
    INSERT INTO events(event_id,event_type,user_id,timestamp,event_details,source,created_at,updated_at)
    VALUES(gen_random_uuid(),'security.settings.updated',$1,now(),$2::json,'admin_security_settings_controller',now(),now()) RETURNING id)
    INSERT INTO event_deliveries(event_id,kind) SELECT id,kind FROM audit CROSS JOIN (VALUES ('broadcast'),('rules')) AS t(kind)`, admin, string(payload))
	return err
}
