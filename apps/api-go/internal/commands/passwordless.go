package commands

import (
	"context"
	"crypto/sha256"
	"encoding/json"
	"errors"
	"fmt"
	"net"
	"net/http"
	"regexp"
	"strconv"
	"strings"
	"time"
	"unicode/utf8"

	"github.com/jackc/pgx/v5"
	"golang.org/x/crypto/bcrypt"
	"open-casino/api-go/internal/access"
)

// The unauthenticated flow uses its own challenge namespace, distinct from
// signed-in email verification.
type loginChallenge struct {
	id, channel, address, intent, device, hash string
	country                                    *int64
	terms                                      *time.Time
	attempts, resends                          int
	last, expires                              int64
}

var loginID = regexp.MustCompile("^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$")
var loginDigits = regexp.MustCompile("^[0-9]{6}$")
var errLoginDelivery = errors.New("challenge delivery failed")

func loginError(key, msg string) emailResult {
	return emailResult{422, fields{"message": msg, "errors": fields{key: []string{msg}}}}
}

func (s pilot) passwordless(w http.ResponseWriter, r *http.Request) {
	w.Header().Set("Cache-Control", "private, no-store")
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
	action := strings.TrimPrefix(r.URL.Path, "/api/player/auth/")
	ip, _, err := net.SplitHostPort(r.RemoteAddr)
	if err != nil {
		fail(w, err)
		return
	}
	limit := 10
	if action == "verify" {
		limit = 20
	}
	// Laravel's unnamed throttle shares one guest signature across these routes.
	hits, seconds, err := loginBucket(ctx, s.main, "ip", ip, limit, 60)
	if err != nil {
		fail(w, err)
		return
	}
	w.Header().Set("X-RateLimit-Limit", strconv.Itoa(limit))
	w.Header().Set("X-RateLimit-Remaining", strconv.Itoa(max(0, limit-hits)))
	if hits > limit {
		w.Header().Set("Retry-After", strconv.Itoa(seconds))
		send(w, 429, fields{"message": "Too Many Attempts."})
		return
	}
	input, ok := catalogInput(w, r)
	if !ok {
		return
	}
	ch, code, rejection := loginInput(action, input)
	if rejection.status != 0 {
		send(w, rejection.status, rejection.body)
		return
	}
	var out emailResult
	err = pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
		if action == "start" {
			var flow string
			if err := tx.QueryRow(ctx, `SELECT payload #>> '{}' FROM settings WHERE "group"='security' AND name='registration_flow'`).Scan(&flow); err != nil {
				return err
			}
			ch.channel = flow
			switch flow {
			case "email":
				ch.address = strings.ToLower(ch.address)
				if !validLoginAddress(ch.address) {
					out = loginError("identifier", "Enter a valid email address.")
					return nil
				}
			case "phone":
				ch.address = loginPhone(ch.address)
				if ch.address == "" {
					out = loginError("identifier", "Enter a valid Nigerian phone number.")
					return nil
				}
			default:
				return errLoginDelivery
			}
			n, retry, err := loginBucket(ctx, tx, ch.channel, ch.address, 5, 3600)
			if err != nil {
				return err
			}
			if n > 5 {
				w.Header().Set("Retry-After", strconv.Itoa(retry))
				out = emailResult{429, fields{"message": "Too many verification codes requested. Please try again later."}}
				return nil
			}
			if err := tx.QueryRow(ctx, `SELECT gen_random_uuid()::text,(SELECT id FROM countries WHERE code=$1),
        CASE WHEN $2::text='register' THEN date_trunc('second',now()) END`, geo["country_code"], ch.intent).Scan(&ch.id, &ch.country, &ch.terms); err != nil {
				return err
			}
			out, err = ch.deliver(ctx, tx, false)
			return err
		}
		err := tx.QueryRow(ctx, `SELECT channel,address,intent,device,country_id,terms,code_hash,attempts,resends,last_sent,expires
     FROM login_challenges WHERE id=$1 FOR UPDATE`, ch.id).Scan(&ch.channel, &ch.address, &ch.intent, &ch.device, &ch.country, &ch.terms, &ch.hash, &ch.attempts, &ch.resends, &ch.last, &ch.expires)
		if err != nil && !errors.Is(err, pgx.ErrNoRows) {
			return err
		}
		if ch.expires <= time.Now().Unix() {
			out = loginError("challenge_id", "The verification challenge is invalid or expired.")
			return ch.consume(ctx, tx)
		}
		if action == "resend" {
			out, err = ch.deliver(ctx, tx, true)
		} else {
			out, err = ch.verify(ctx, tx, code)
		}
		return err
	})
	if errors.Is(err, errLoginDelivery) {
		send(w, 503, fields{"message": "Authentication codes are temporarily unavailable. Please try again later."})
		return
	}
	if err != nil {
		fail(w, err)
		return
	}
	send(w, out.status, out.body)
}

type loginQuery interface {
	QueryRow(context.Context, string, ...any) pgx.Row
}

// The IP quota survives a failed request. The identifier quota shares the
// delivery transaction so a failed send does not consume an hourly slot.
func loginBucket(ctx context.Context, q loginQuery, kind, value string, limit, ttl int) (int, int, error) {
	key := fmt.Sprintf("%s:%x", kind, sha256.Sum256([]byte(value)))
	var hits, seconds int
	err := q.QueryRow(ctx, `INSERT INTO login_limits AS l(bucket,hits,expires) VALUES($1,1,$2::bigint+$3::int)
 ON CONFLICT(bucket) DO UPDATE SET hits=CASE WHEN l.expires<=$2 THEN 1 WHEN l.hits<$4::int THEN l.hits+1 ELSE l.hits END,
 limited=(l.expires>$2 AND l.hits>=$4),
 expires=CASE WHEN l.expires<=$2 THEN excluded.expires ELSE l.expires END
 RETURNING CASE WHEN limited THEN $4+1 ELSE hits END,expires-$2`,
		key, time.Now().Unix(), ttl, limit).Scan(&hits, &seconds)
	return hits, seconds, err
}

var nonDigits = regexp.MustCompile("[^0-9]+")
var nationalNumber = regexp.MustCompile("^[789][0-9]{9}$")

func loginPhone(raw string) string {
	digits := nonDigits.ReplaceAllString(raw, "")
	if strings.HasPrefix(digits, "234") {
		digits = digits[3:]
	} else {
		digits = strings.TrimPrefix(digits, "0")
	}
	if !nationalNumber.MatchString(digits) {
		return ""
	}
	return "+234" + digits
}

func validLoginAddress(email string) bool {
	local, domain, ok := strings.Cut(email, "@")
	return ok && len(email) <= 254 && len(local) <= 64 && senderLocal.MatchString(local) && !strings.HasPrefix(local, ".") && !strings.HasSuffix(local, ".") && !strings.Contains(local, "..") && senderDomain.MatchString(domain)
}

func loginInput(action string, input fields) (loginChallenge, string, emailResult) {
	var ch loginChallenge
	var code, first string
	problems := fields{}
	add := func(key, msg string) {
		if first == "" {
			first = msg
		}
		problems[key] = []string{msg}
	}
	field := func(key string, optional bool) string {
		raw := input[key]
		v, isString := raw.(string)
		v = strings.TrimSpace(v)
		label := "The " + strings.ReplaceAll(key, "_", " ") + " field "
		switch {
		case raw == nil || isString && v == "":
			if !optional {
				add(key, label+"is required.")
			}
		case !isString:
			add(key, label+"must be a string.")
		case utf8.RuneCountInString(v) > 255:
			add(key, label+"must not be greater than 255 characters.")
		}
		return v
	}
	if action == "start" {
		ch.intent = field("intent", false)
		if ch.intent != "" && ch.intent != "register" && ch.intent != "login" {
			add("intent", "The selected intent is invalid.")
		}
		ch.address = field("identifier", false)
		if ch.intent == "register" {
			raw := input["terms_accepted"]
			if v, ok := raw.(string); ok {
				raw = strings.TrimSpace(v)
			}
			switch raw {
			case nil, "":
				add("terms_accepted", "The terms accepted field is required.")
			case true, json.Number("1"), "1", "yes", "on", "true":
			default:
				add("terms_accepted", "The terms accepted field must be accepted.")
			}
		}
		ch.device = field("device_name", true)
		if ch.device == "" {
			ch.device = "player"
		}
	} else {
		ch.id = field("challenge_id", false)
		if ch.id != "" && !loginID.MatchString(ch.id) {
			add("challenge_id", "The challenge id field must be a valid UUID.")
		}
		if action == "verify" {
			switch v := input["code"].(type) {
			case string:
				code = strings.TrimSpace(v)
			case json.Number:
				code = v.String()
			}
			if input["code"] == nil || input["code"] == "" {
				add("code", "The code field is required.")
			} else if !loginDigits.MatchString(code) {
				add("code", "The code field must be 6 digits.")
			}
		}
	}
	if first != "" {
		if n := len(problems) - 1; n > 0 {
			suffix := "error"
			if n > 1 {
				suffix += "s"
			}
			first += fmt.Sprintf(" (and %d more %s)", n, suffix)
		}
		return ch, "", emailResult{422, fields{"message": first, "errors": problems}}
	}
	return ch, code, emailResult{}
}

func (ch loginChallenge) deliver(ctx context.Context, tx pgx.Tx, resend bool) (emailResult, error) {
	now := time.Now().Unix()
	event, message := "otp.player.requested", "Verification code sent."
	if resend {
		if wait := 30 - (now - ch.last); wait > 0 {
			return loginError("challenge_id", fmt.Sprintf("You can request a new code in %d seconds.", wait)), nil
		}
		if ch.resends >= 5 {
			return loginError("challenge_id", "Resend limit reached. Start again later."), nil
		}
		event, message = "otp.player.resend_requested", "A new verification code was sent."
		ch.resends++
	}
	code, hash, err := newOTPCode()
	if err != nil {
		return emailResult{}, err
	}
	if runtime, ok := ctx.Value(deliveryContext{}).(*Options); ok {
		if err = runtime.SendCode(ctx, ch.channel, ch.address, code); err != nil {
			return emailResult{}, errLoginDelivery
		}
	} else {
		if ch.channel == "email" {
			if _, err = recordFallback(ctx, tx); err != nil {
				return emailResult{}, errLoginDelivery
			}
		}
		envelope, err := sealFixtureCode(ctx, tx, code)
		if err != nil {
			return emailResult{}, errLoginDelivery
		}
		if _, err = tx.Exec(ctx, "INSERT INTO contract_login_mail(challenge,address,envelope,channel) VALUES($1,$2,$3,$4)", ch.id, ch.address, envelope, ch.channel); err != nil {
			return emailResult{}, errLoginDelivery
		}
	}
	if resend {
		_, err = tx.Exec(ctx, `UPDATE login_challenges SET code_hash=$2,attempts=0,resends=$3,last_sent=$4,expires=$5 WHERE id=$1`, ch.id, string(hash), ch.resends, now, now+300)
	} else {
		_, err = tx.Exec(ctx, `INSERT INTO login_challenges(id,address,intent,device,country_id,terms,code_hash,attempts,resends,last_sent,expires,channel)
    VALUES($1,$2,$3,$4,$5,$6,$7,0,0,$8,$9,$10)`, ch.id, ch.address, ch.intent, ch.device, ch.country, ch.terms, string(hash), now, now+300, ch.channel)
	}
	if err != nil {
		return emailResult{}, err
	}
	if err = ch.record(ctx, tx, event, nil); err != nil {
		return emailResult{}, err
	}
	var masked string
	if ch.channel == "phone" {
		masked = ch.address[:7] + "***" + ch.address[len(ch.address)-4:]
	} else {
		_, domain, _ := strings.Cut(ch.address, "@")
		masked = ch.address[:1] + "***@" + domain
	}
	return emailResult{200, fields{"message": message, "data": fields{"challenge_id": ch.id, "identifier_type": ch.channel, "intent": ch.intent,
		"masked_identifier": masked, "otp_expires_in_seconds": 300, "resend_available_in_seconds": 30}}}, nil
}

const loginSource = "player_passwordless_auth_service"

func (ch loginChallenge) record(ctx context.Context, tx pgx.Tx, kind string, user any) error {
	return recordAuthEvent(ctx, tx, kind, user, loginSource, nil, nil, fields{"identifier_type": ch.channel, "intent": ch.intent, "challenge_id": ch.id})
}

func (ch loginChallenge) consume(ctx context.Context, tx pgx.Tx) error {
	_, err := tx.Exec(ctx, "DELETE FROM login_challenges WHERE id=$1", ch.id)
	return err
}

func (ch loginChallenge) verify(ctx context.Context, tx pgx.Tx, code string) (emailResult, error) {
	if ch.attempts >= 5 {
		return loginError("code", "Too many invalid attempts. Request a new code."), ch.consume(ctx, tx)
	}
	if err := bcrypt.CompareHashAndPassword([]byte(ch.hash), []byte(code)); err != nil {
		if !errors.Is(err, bcrypt.ErrMismatchedHashAndPassword) {
			return emailResult{}, err
		}
		_, err = tx.Exec(ctx, "UPDATE login_challenges SET attempts=attempts+1 WHERE id=$1", ch.id)
		return loginError("code", "The verification code is incorrect."), err
	}
	if err := ch.consume(ctx, tx); err != nil {
		return emailResult{}, err
	}
	return ch.login(ctx, tx)
}
