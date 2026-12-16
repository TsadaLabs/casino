package commands

import (
	"crypto/sha256"
	"crypto/subtle"
	"encoding/hex"
	"encoding/json"
	"errors"
	"net/http"
	"regexp"
	"strings"
	"unicode/utf8"

	"github.com/jackc/pgx/v5"
)

var uuidPattern = regexp.MustCompile("(?i)^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$")
var errVisitorMismatch = errors.New("visitor mismatch")

func (s pilot) tracking(w http.ResponseWriter, r *http.Request) {
	ctx := r.Context()
	var expected, incident string
	// Only a digest of a synthetic token exists in this test fixture.
	var err error
	if s.runtime != nil {
		if len(s.runtime.TrackingToken) < 32 {
			send(w, 403, fields{"message": "Forbidden."})
			return
		}
		expected = ticketHash(s.runtime.TrackingToken)
		incident = ticket(32)
	} else {
		err = s.main.QueryRow(ctx, "SELECT digest,gen_random_uuid()::text FROM contract_tracking_guard").Scan(&expected, &incident)
	}
	if err != nil {
		fail(w, err)
		return
	}
	token := r.Header.Get("X-Internal-Token")
	digest := sha256.Sum256([]byte(token))
	if token == "" || subtle.ConstantTimeCompare([]byte(expected), []byte(hex.EncodeToString(digest[:]))) != 1 {
		send(w, 403, fields{"message": "Forbidden.", "error_code": "forbidden_internal_request", "error_id": incident})
		return
	}
	var in fields
	raw, err := readJSON(w, r)
	if err != nil || json.Unmarshal(raw, &in) != nil {
		send(w, 422, fields{"message": "Invalid request."})
		return
	}
	if !validateTracking(w, in) {
		return
	}
	if in["userId"] != nil {
		var exists bool
		err = s.main.QueryRow(ctx, "SELECT EXISTS(SELECT 1 FROM users WHERE id::text=$1::jsonb->>'userId')", string(raw)).Scan(&exists)
		if err != nil {
			fail(w, err)
			return
		}
		if !exists {
			invalid(w, "userId", "The selected user id is invalid.")
			return
		}
	}
	data, err := json.Marshal(in)
	if err != nil {
		fail(w, err)
		return
	}
	var visitorCreated, sessionCreated bool
	err = pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
		var visitorID int64
		// The visitor row serializes first-session detection. Never replace
		// existing attribution on a repeated request.
		err := tx.QueryRow(ctx, `WITH input AS (SELECT $1::jsonb AS j)
    INSERT INTO visitors(visitor_id,first_seen_at,last_seen_at,first_user_agent,first_ip,first_country,created_at,updated_at)
    SELECT (j->>'visitorId')::uuid,now(),now(),j->>'userAgent',j->>'ip',upper(j->>'country'),now(),now() FROM input
    ON CONFLICT(visitor_id) DO NOTHING RETURNING id`, string(data)).Scan(&visitorID)
		visitorCreated = err == nil
		if errors.Is(err, pgx.ErrNoRows) {
			err = tx.QueryRow(ctx, "UPDATE visitors SET last_seen_at=now(),updated_at=now() WHERE visitor_id=$1 RETURNING id", in["visitorId"]).Scan(&visitorID)
		}
		if err != nil {
			return err
		}
		tag, err := tx.Exec(ctx, insertSession, string(data), visitorID)
		if err != nil {
			return err
		}
		sessionCreated = tag.RowsAffected() == 1
		if !sessionCreated {
			tag, err = tx.Exec(ctx, `UPDATE frontend_sessions SET user_id=coalesce(user_id,($1::jsonb->>'userId')::bigint),
        last_activity_at=now(),updated_at=now() WHERE session_id=($1::jsonb->>'sessionId')::uuid AND visitor_id=$2`, string(data), visitorID)
			if err != nil {
				return err
			}
			if tag.RowsAffected() != 1 {
				return errVisitorMismatch
			}
		}
		details := fields{
			"visitor_id": in["visitorId"], "session_id": in["sessionId"], "visitor_created": visitorCreated, "session_created": sessionCreated,
			"full_url": in["fullUrl"], "path": in["path"], "query": in["query"], "attribution": in["attribution"],
			"referrer": in["referrer"], "user_agent": in["userAgent"], "accept_language": in["acceptLanguage"],
			"ip": in["ip"], "country": in["country"], "cf_ray": in["cfRay"],
		}
		payload, err := json.Marshal(details)
		if err != nil {
			return err
		}
		_, err = tx.Exec(ctx, `WITH audit AS (
    INSERT INTO events(event_id,event_type,user_id,timestamp,event_details,incident_id,provider_name,source,created_at,updated_at)
     VALUES(gen_random_uuid(),'frontend.tracking.bootstrapped',($1::jsonb->>'userId')::bigint,now(),$2::json,
      $3,'frontend-tracking','frontend_tracking_bootstrap_controller',now(),now()) RETURNING id)
    INSERT INTO event_deliveries(event_id,kind) SELECT id,kind FROM audit CROSS JOIN (VALUES ('broadcast'),('rules')) AS t(kind)`,
			string(data), string(payload), incident)
		return err
	})
	if errors.Is(err, errVisitorMismatch) {
		send(w, 409, fields{"message": "Session is already linked to another visitor.", "error_code": "session_visitor_mismatch", "error_id": incident})
		return
	}
	if err != nil {
		fail(w, err)
		return
	}
	send(w, 200, fields{"ok": true, "visitorId": in["visitorId"], "sessionId": in["sessionId"], "visitorCreated": visitorCreated, "sessionCreated": sessionCreated})
}

func validateTracking(w http.ResponseWriter, in fields) bool {
	errors := map[string][]string{}
	message := ""
	for _, field := range []string{"visitorId", "sessionId"} {
		id, _ := in[field].(string)
		if !uuidPattern.MatchString(id) {
			issue := "The " + strings.TrimSuffix(field, "Id") + " id field must be a valid UUID."
			errors[field] = []string{issue}
			if message == "" {
				message = issue
			}
		}
	}
	if len(errors) > 0 {
		if len(errors) > 1 {
			message += " (and 1 more error)"
		}
		send(w, 422, fields{"message": message, "errors": errors})
		return false
	}
	for key, limit := range map[string]int{"fullUrl": 4096, "path": 2048, "referrer": 4096, "userAgent": 1024, "acceptLanguage": 255, "ip": 64, "country": 2, "cfRay": 128} {
		if in[key] == nil {
			continue
		}
		v, ok := in[key].(string)
		v = strings.TrimSpace(v)
		if !ok || utf8.RuneCountInString(v) > limit || (key == "country" && v != "" && utf8.RuneCountInString(v) != 2) {
			invalid(w, key, "Invalid tracking field.")
			return false
		}
		if v == "" {
			in[key] = nil
		} else {
			in[key] = v
		}
	}
	if in["query"] != nil {
		switch in["query"].(type) {
		case map[string]any, []any:
		default:
			invalid(w, "query", "The query field must be an array.")
			return false
		}
	}
	attrs, ok := in["attribution"].(map[string]any)
	if !ok {
		invalid(w, "attribution", "The attribution field is required.")
		return false
	}
	for _, key := range []string{"utmSource", "utmMedium", "utmCampaign", "utmContent", "utmTerm", "gclid", "fbclid", "ttclid", "msclkid", "affiliateCode", "promoCode"} {
		item, present := attrs[key]
		text, valid := item.(string)
		if !present || (item != nil && (!valid || utf8.RuneCountInString(text) > 255)) {
			invalid(w, "attribution."+key, "Invalid attribution field.")
			return false
		}
		if valid {
			if strings.TrimSpace(text) == "" {
				attrs[key] = nil
			} else {
				attrs[key] = strings.TrimSpace(text)
			}
		}
	}
	return true
}

const insertSession = `
 WITH input AS (SELECT $1::jsonb AS j,$1::jsonb->'attribution' AS a)
 INSERT INTO frontend_sessions (
 session_id,visitor_id,user_id,started_at,last_activity_at,entry_url,entry_path,entry_referrer,entry_user_agent,
 entry_accept_language,entry_ip,entry_country,entry_cf_ray,utm_source,utm_medium,utm_campaign,utm_content,utm_term,
 gclid,fbclid,ttclid,msclkid,affiliate_code,promo_code,is_first_session_for_visitor,created_at,updated_at)
 SELECT (j->>'sessionId')::uuid,$2::bigint,(j->>'userId')::bigint,now(),now(),j->>'fullUrl',j->>'path',j->>'referrer',j->>'userAgent',
 j->>'acceptLanguage',j->>'ip',upper(j->>'country'),j->>'cfRay',a->>'utmSource',a->>'utmMedium',a->>'utmCampaign',a->>'utmContent',a->>'utmTerm',
 a->>'gclid',a->>'fbclid',a->>'ttclid',a->>'msclkid',a->>'affiliateCode',a->>'promoCode',
 NOT EXISTS(SELECT 1 FROM frontend_sessions WHERE visitor_id=$2::bigint),now(),now()
 FROM input ON CONFLICT(session_id) DO NOTHING`
