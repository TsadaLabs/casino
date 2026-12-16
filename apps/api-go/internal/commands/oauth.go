package commands

import (
	"context"
	"crypto/rand"
	"crypto/sha256"
	"encoding/hex"
	"errors"
	"github.com/jackc/pgx/v5"
	"net/http"
	"net/url"
	"open-casino/api-go/internal/access"
	"strings"
	"time"
	"unicode/utf8"
)

func ticket(n int) string {
	b := make([]byte, n/2)
	rand.Read(b)
	return hex.EncodeToString(b)
}
func ticketHash(raw string) string { d := sha256.Sum256([]byte(raw)); return hex.EncodeToString(d[:]) }

func (s pilot) oauth(w http.ResponseWriter, r *http.Request) {
	w.Header().Set("Cache-Control", "private, no-store")
	w.Header().Set("Referrer-Policy", "no-referrer")
	ctx := r.Context()
	geo, err := access.CountryDecision(s.main, r, "country_blocked_")
	if err != nil {
		fail(w, err)
		return
	}
	if geo["is_allowed"] == false {
		delete(geo, "is_allowed")
		send(w, 451, geo)
		return
	}
	if r.Method == "POST" {
		s.oauthExchange(w, r)
		return
	}
	provider := r.PathValue("provider")
	callback := strings.HasSuffix(r.URL.Path, "/callback")
	base := "https://app.example.test/auth/oauth/callback?"
	api := "https://api.example.test"
	if s.runtime != nil {
		api = s.runtime.PublicAPI
		base = s.runtime.PlayerOrigin + "/auth/oauth/callback?"
	}
	intent := "login"
	q := r.URL.Query()
	redirect := func(target string) { w.Header().Set("Location", target); w.WriteHeader(302) }
	reject := func(message string) {
		if !callback {
			invalid(w, "provider", message)
			return
		}
		redirect(base + url.Values{"error": {"oauth_failed"}, "provider": {provider}, "intent": {intent}, "message": {message}}.Encode())
	}
	if provider != "google" && provider != "facebook" {
		base = "/auth/oauth/callback?"
		reject("Unsupported OAuth provider.")
		return
	}
	var client string
	callbackURL := api + "/api/player/oauth/" + provider + "/callback"
	if s.runtime != nil {
		o := s.runtime.OAuth[provider]
		if api == "" || s.runtime.PlayerOrigin == "" || o.ID == "" || o.Secret == "" {
			reject("OAuth provider is not configured.")
			return
		}
		err = s.main.QueryRow(ctx, `SELECT config #>> '{oauth,client_id}' FROM providers WHERE type='auth' AND is_active AND slug=$1 AND config #>> '{oauth,provider}'=$2`, provider+"-oauth", provider).Scan(&client)
		if client != o.ID {
			reject("OAuth provider is not configured.")
			return
		}
	} else {
		err = s.main.QueryRow(ctx, `SELECT config #>> '{oauth,client_id}' FROM providers WHERE type='auth' AND is_active AND slug=$1
 AND config #>> '{oauth,provider}'=$2 AND length(trim(config #>> '{oauth,client_secret}'))>0`, provider+"-oauth", provider).Scan(&client)
	}
	if errors.Is(err, pgx.ErrNoRows) || err == nil && strings.TrimSpace(client) == "" {
		reject("OAuth provider is not configured.")
		return
	}
	if err != nil {
		fail(w, err)
		return
	}
	if !callback {
		intent = q.Get("intent")
		if intent == "" {
			invalid(w, "intent", "The intent field is required.")
			return
		}
		if intent != "login" && intent != "register" {
			invalid(w, "intent", "The selected intent is invalid.")
			return
		}
		if intent == "register" {
			switch q.Get("terms_accepted") {
			case "1", "true", "on", "yes":
			case "":
				invalid(w, "terms_accepted", "The terms accepted field is required.")
				return
			default:
				invalid(w, "terms_accepted", "The terms accepted field must be accepted.")
				return
			}
		}
		state := ticket(48)
		_, err = s.main.Exec(ctx, `INSERT INTO oauth_state(digest,provider,intent,terms,country_id,expires)
 VALUES($1,$2,$3,CASE WHEN $3::text='register' THEN date_trunc('second',now()) END,(SELECT id FROM countries WHERE code=$4),now()+interval '600 seconds')`, ticketHash(state), provider, intent, geo["country_code"])
		if err != nil {
			fail(w, err)
			return
		}
		target := "https://www.facebook.com/v20.0/dialog/oauth?"
		params := url.Values{"client_id": {client}, "redirect_uri": {callbackURL}, "response_type": {"code"}, "state": {state}, "scope": {"email,public_profile"}}
		if provider == "google" {
			target = "https://accounts.google.com/o/oauth2/v2/auth?"
			params.Set("scope", "openid email profile")
			params.Set("access_type", "online")
			params.Set("prompt", "select_account")
		}
		redirect(target + params.Encode())
		return
	}
	if q.Get("error") != "" {
		msg := q.Get("error_description")
		if msg == "" {
			msg = q.Get("error")
		}
		reject(msg)
		return
	}
	var ch loginChallenge
	var owner string
	err = s.main.QueryRow(ctx, `DELETE FROM oauth_state WHERE digest=$1 AND expires>now() RETURNING provider,intent,terms,country_id`, ticketHash(q.Get("state"))).Scan(&owner, &ch.intent, &ch.terms, &ch.country)
	if errors.Is(err, pgx.ErrNoRows) || err == nil && (owner != provider || ch.intent != "login" && ch.intent != "register") {
		reject("OAuth state is invalid or expired.")
		return
	}
	if err != nil {
		fail(w, err)
		return
	}
	intent = ch.intent
	if q.Get("code") == "" {
		reject("OAuth authorization code is missing.")
		return
	}
	// The provider substitute recognizes only pre-issued one-time fixture codes.
	var sub, email string
	var avatar *string
	if s.runtime != nil {
		sub, email, avatar, err = s.runtime.OAuth[provider].profile(ctx, provider, q.Get("code"), callbackURL)
	} else {
		err = s.main.QueryRow(ctx, `DELETE FROM contract_oauth_profiles WHERE provider=$1 AND digest=$2 AND expires>now()
 RETURNING subject,email,avatar`, provider, ticketHash(q.Get("code"))).Scan(&sub, &email, &avatar)
	}
	if errors.Is(err, pgx.ErrNoRows) {
		reject("OAuth token exchange failed.")
		return
	}
	if err != nil {
		fail(w, err)
		return
	}
	sub = strings.TrimSpace(sub)
	ch.address = strings.ToLower(strings.TrimSpace(email))
	if sub == "" {
		reject("OAuth provider did not return an account identifier.")
		return
	}
	if !validLoginAddress(ch.address) {
		reject("Your social account did not provide an email address.")
		return
	}
	code := ticket(64)
	err = pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error { return ch.linkOAuth(ctx, tx, provider, sub, avatar, code) })
	var denied *oauthDenial
	if errors.As(err, &denied) {
		reject(denied.Error())
		return
	}
	if err != nil {
		fail(w, err)
		return
	}
	redirect(base + url.Values{"code": {code}, "provider": {provider}, "intent": {intent}}.Encode())
}

type oauthDenial struct{ message string }

func (d *oauthDenial) Error() string { return d.message }
func (ch loginChallenge) linkOAuth(ctx context.Context, tx pgx.Tx, provider, sub string, avatar *string, code string) error {
	for _, key := range []string{"oauth:" + provider + ":" + sub, "player-login:" + ch.address} {
		if _, err := tx.Exec(ctx, "SELECT pg_advisory_xact_lock(hashtextextended($1,0))", key); err != nil {
			return err
		}
	}
	var id int64
	err := tx.QueryRow(ctx, "SELECT user_id FROM social_accounts WHERE provider=$1 AND provider_user_id=$2 FOR UPDATE", provider, sub).Scan(&id)
	event := "auth.player.login"
	if errors.Is(err, pgx.ErrNoRows) {
		var exists bool
		if err = tx.QueryRow(ctx, "SELECT EXISTS(SELECT 1 FROM users WHERE email=$1)", ch.address).Scan(&exists); err != nil {
			return err
		}
		if exists {
			return &oauthDenial{"An account with this email already exists. Please log in with email and link this provider from your account settings."}
		}
		if ch.intent != "register" || ch.terms == nil {
			return &oauthDenial{"No account was found. Register to create one."}
		}
		id, err = ch.register(ctx, tx, "email")
		if err != nil {
			return err
		}
		event = "auth.player.registered"
		_, err = tx.Exec(ctx, `INSERT INTO social_accounts(provider,provider_user_id,user_id,email,avatar_url,created_at,updated_at) VALUES($1,$2,$3,$4,$5,now(),now())`, provider, sub, id, ch.address, avatar)
	} else if err == nil {
		_, err = tx.Exec(ctx, "UPDATE social_accounts SET email=$3,avatar_url=$4,updated_at=now() WHERE provider=$1 AND provider_user_id=$2", provider, sub, ch.address, avatar)
	}
	if err != nil {
		return err
	}
	var email *string
	var terms *time.Time
	err = tx.QueryRow(ctx, `UPDATE users SET terms_accepted_at=coalesce(terms_accepted_at,$2::timestamptz) WHERE id=$1 AND role='player' RETURNING email,terms_accepted_at`, id, ch.terms).Scan(&email, &terms)
	if errors.Is(err, pgx.ErrNoRows) {
		return &oauthDenial{"This social account is not linked to a player account."}
	}
	if err != nil {
		return err
	}
	var accepted any
	if terms != nil {
		accepted = terms.UTC().Format("2006-01-02T15:04:05.000000Z")
	}
	if err = recordAuthEvent(ctx, tx, event, id, "player_oauth", nil, nil, fields{"email": email, "provider": provider, "intent": ch.intent, "status": "success", "terms_accepted_at": accepted, "requires_email_verification": false}); err != nil {
		return err
	}
	_, err = tx.Exec(ctx, "INSERT INTO oauth_exchange(digest,user_id,expires) VALUES($1,$2,now()+interval '300 seconds')", ticketHash(code), id)
	return err
}
func (s pilot) oauthExchange(w http.ResponseWriter, r *http.Request) {
	in, ok := catalogInput(w, r)
	if !ok {
		return
	}
	code, ok := in["code"].(string)
	code = strings.TrimSpace(code)
	if !ok || code == "" {
		invalid(w, "code", "The code field is required.")
		return
	}
	if utf8.RuneCountInString(code) > 255 {
		invalid(w, "code", "The code field must not be greater than 255 characters.")
		return
	}
	device, ok := in["device_name"].(string)
	device = strings.TrimSpace(device)
	if !ok && in["device_name"] != nil {
		invalid(w, "device_name", "The device name field must be a string.")
		return
	}
	if device == "" {
		device = "player"
	}
	if utf8.RuneCountInString(device) > 255 {
		invalid(w, "device_name", "The device name field must not be greater than 255 characters.")
		return
	}
	ctx := r.Context()
	result := loginError("code", "OAuth exchange code is invalid or expired.")
	err := pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
		var id int64
		err := tx.QueryRow(ctx, `DELETE FROM oauth_exchange WHERE digest=$1 AND expires>now() RETURNING user_id`, ticketHash(code)).Scan(&id)
		if errors.Is(err, pgx.ErrNoRows) {
			return nil
		}
		if err != nil {
			return err
		}
		var role string
		err = tx.QueryRow(ctx, "SELECT role FROM users WHERE id=$1 FOR UPDATE", id).Scan(&role)
		if errors.Is(err, pgx.ErrNoRows) || err == nil && role != "player" {
			return nil
		}
		if err != nil {
			return err
		}
		result, err = issuePlayerSession(ctx, tx, id, device)
		return err
	})
	if err != nil {
		fail(w, err)
		return
	}
	send(w, result.status, result.body)
}
