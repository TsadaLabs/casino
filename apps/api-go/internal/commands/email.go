package commands

import (
	"context"
	"crypto/rand"
	"encoding/base64"
	"encoding/json"
	"errors"
	"fmt"
	"math/big"
	"net/http"
	"strings"
	"time"
	"unicode/utf8"

	"github.com/jackc/pgx/v5"
	"golang.org/x/crypto/bcrypt"
	"golang.org/x/crypto/nacl/box"
)

// Test-only, purpose-bound challenges for existing accounts. The caller locks
// the account and checks its role before looking up or issuing a code.
type emailChallenge struct {
	user                   int64
	address, hash, purpose string
	attempts, resends      int
	window, last, expires  int64
}
type emailResult struct {
	status int
	body   fields
}

func emailFailure(status int, key, code, message string) emailResult {
	return emailResult{status, fields{"message": message, "error_code": code, "errors": fields{key: []string{message}}}}
}

func (s pilot) playerEmail(w http.ResponseWriter, r *http.Request) {
	actor, ok := s.playerAccess(w, r)
	if !ok {
		return
	}
	if actor.Role != "player" {
		send(w, 403, fields{"message": "Forbidden."})
		return
	}
	verify := strings.HasSuffix(r.URL.Path, "/verify")
	var code string
	if verify {
		input, ok := catalogInput(w, r)
		if !ok {
			return
		}
		code, ok = input["code"].(string)
		code = strings.TrimSpace(code)
		switch {
		case input["code"] == nil || ok && code == "":
			invalid(w, "code", "The code field is required.")
			return
		case !ok:
			invalid(w, "code", "The code field must be a string.")
			return
		case utf8.RuneCountInString(code) != 6:
			invalid(w, "code", "The code field must be 6 characters.")
			return
		}
	}
	ctx := r.Context()
	var result emailResult
	err := pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
		// Lock the account first, including on the very first issue. Consume
		// a challenge, mark verification and record delivery intents atomically.
		ch := emailChallenge{user: actor.ID, purpose: "player"}
		var verified bool
		err := tx.QueryRow(ctx, `SELECT coalesce(email,''),email_verified_at IS NOT NULL FROM users
   WHERE id=$1 AND role='player' FOR UPDATE`, actor.ID).Scan(&ch.address, &verified)
		if err != nil {
			return err
		}
		if ch.address == "" {
			msg := "Add an email address before requesting email verification."
			if verify {
				msg = "Add an email address before verifying it."
			}
			result = emailResult{422, fields{"message": msg, "errors": fields{"email": []string{msg}}}}
			return nil
		}
		if !verify && verified {
			result = emailFailure(409, "email", "OTP_ALREADY_VERIFIED", "Email is already verified.")
			return nil
		}
		now := time.Now().Unix()
		if err = ch.load(ctx, tx, now); err != nil {
			return err
		}
		if verify {
			result, err = ch.verify(ctx, tx, code)
		} else {
			result, err = ch.issue(ctx, tx, now)
		}
		return err
	})
	if err != nil {
		fail(w, err)
		return
	}
	send(w, result.status, result.body)
}

func (ch *emailChallenge) load(ctx context.Context, tx pgx.Tx, now int64) error {
	err := tx.QueryRow(ctx, `SELECT code_hash,attempts,resend_count,window_start,last_sent,expires FROM account_challenges
   WHERE user_id=$1 AND address=$2 AND purpose=$3 AND expires>$4 FOR UPDATE`, ch.user, ch.address, ch.purpose, now).Scan(&ch.hash, &ch.attempts, &ch.resends, &ch.window, &ch.last, &ch.expires)
	if errors.Is(err, pgx.ErrNoRows) {
		return nil
	}
	return err
}

func (ch emailChallenge) issue(ctx context.Context, tx pgx.Tx, now int64) (emailResult, error) {
	if elapsed := now - ch.last; elapsed >= 0 && elapsed < 60 {
		result := emailFailure(429, "email", "OTP_COOLDOWN", "You can request a new code a bit later.")
		result.body["meta"] = fields{"resend_available_in_seconds": 60 - elapsed}
		return result, nil
	}
	if ch.hash == "" || now-ch.window >= 86400 {
		ch.window = now
		ch.resends = 0
	}
	if ch.resends >= 5 {
		return emailFailure(429, "email", "OTP_RESEND_LIMIT", "Resend limit reached. Please try again later."), nil
	}
	if ch.hash != "" {
		ch.resends++
	}
	code, hash, err := newOTPCode()
	if err != nil {
		return emailResult{}, err
	}
	_, err = tx.Exec(ctx, `INSERT INTO account_challenges(user_id,address,code_hash,attempts,resend_count,window_start,last_sent,expires,purpose)
 VALUES($1,$2,$3,0,$4,$5,$6,$7,$8) ON CONFLICT(user_id) DO UPDATE SET address=excluded.address,purpose=excluded.purpose,
 code_hash=excluded.code_hash,attempts=0,resend_count=excluded.resend_count,window_start=excluded.window_start,
 last_sent=excluded.last_sent,expires=excluded.expires`, ch.user, ch.address, string(hash), ch.resends, ch.window, now, now+600, ch.purpose)
	if err != nil {
		return emailResult{}, err
	}
	if runtime, ok := ctx.Value(deliveryContext{}).(*Options); ok {
		if err = runtime.SendCode(ctx, "email", ch.address, code); err != nil {
			return emailResult{}, errLoginDelivery
		}
	} else {
		// The contract profile uses Laravel's array mailer and has no active mail provider.
		incident, err := recordFallback(ctx, tx)
		if err != nil {
			return emailResult{}, err
		}
		if err = sealFixtureMail(ctx, tx, ch.user, code); err != nil {
			return emailResult{}, err
		}
		if err = recordMail(ctx, tx, ch.purpose+"_registration_otp_sent", incident, ch.user); err != nil {
			return emailResult{}, err
		}
	}
	if ch.purpose == "admin" {
		return ch.adminSent(ctx, tx)
	}
	err = ch.record(ctx, tx, "otp.player.resend_requested", "account_email_verification_requested")
	return emailResult{200, fields{"message": "Verification code has been sent.", "data": fields{"resend_available_in_seconds": 60, "otp_expires_in_seconds": 600}}}, err
}

func newOTPCode() ([]byte, []byte, error) {
	number, err := rand.Int(rand.Reader, big.NewInt(1000000))
	if err != nil {
		return nil, nil, err
	}
	code := []byte(fmt.Sprintf("%06d", number.Int64()))
	hash, err := bcrypt.GenerateFromPassword(code, bcrypt.DefaultCost)
	if err != nil {
		return nil, nil, err
	}
	return code, hash, nil
}

func recordFallback(ctx context.Context, tx pgx.Tx) (string, error) {
	var incident string
	err := tx.QueryRow(ctx, `SELECT 'email_verification_' || gen_random_uuid()::text WHERE NOT EXISTS(
 SELECT 1 FROM providers WHERE type='email' AND is_active)`).Scan(&incident)
	if err != nil {
		return "", err
	}
	if err = recordMail(ctx, tx, "mailer_resolve_fallback", incident, nil); err != nil {
		return "", err
	}
	return incident, nil
}

func sealFixtureMail(ctx context.Context, tx pgx.Tx, user int64, code []byte) error {
	envelope, err := sealFixtureCode(ctx, tx, code)
	if err != nil {
		return err
	}
	_, err = tx.Exec(ctx, "INSERT INTO contract_mail(user_id,envelope) VALUES($1,$2)", user, envelope)
	return err
}

// Only the PHP test process holds the private key for the simulated mailbox.
func sealFixtureCode(ctx context.Context, tx pgx.Tx, code []byte) (string, error) {
	var encoded string
	if err := tx.QueryRow(ctx, "SELECT public_key FROM contract_mailbox").Scan(&encoded); err != nil {
		return "", err
	}
	key, err := base64.StdEncoding.DecodeString(encoded)
	if err != nil || len(key) != 32 {
		return "", errors.New("invalid mailbox")
	}
	sealed, err := box.SealAnonymous(nil, code, (*[32]byte)(key), rand.Reader)
	if err != nil {
		return "", err
	}
	return base64.StdEncoding.EncodeToString(sealed), nil
}

func (ch emailChallenge) consumeCode(ctx context.Context, tx pgx.Tx, code string) (emailResult, error) {
	if ch.hash == "" {
		_, err := tx.Exec(ctx, "DELETE FROM account_challenges WHERE user_id=$1 AND purpose=$2 AND address=$3", ch.user, ch.purpose, ch.address)
		return emailFailure(422, "code", "OTP_INVALID_OR_EXPIRED", "Verification code is invalid or expired."), err
	}
	if ch.attempts >= 5 {
		_, err := tx.Exec(ctx, "DELETE FROM account_challenges WHERE user_id=$1", ch.user)
		return emailFailure(429, "code", "OTP_TOO_MANY_ATTEMPTS", "Too many invalid attempts. Request a new code."), err
	}
	if err := bcrypt.CompareHashAndPassword([]byte(ch.hash), []byte(code)); err != nil {
		if !errors.Is(err, bcrypt.ErrMismatchedHashAndPassword) {
			return emailResult{}, err
		}
		_, err = tx.Exec(ctx, "UPDATE account_challenges SET attempts=attempts+1 WHERE user_id=$1", ch.user)
		return emailFailure(422, "code", "OTP_INVALID", "Verification code is incorrect."), err
	}
	if _, err := tx.Exec(ctx, "DELETE FROM account_challenges WHERE user_id=$1", ch.user); err != nil {
		return emailResult{}, err
	}
	if _, err := tx.Exec(ctx, "UPDATE users SET email_verified_at=coalesce(email_verified_at,now()),updated_at=now() WHERE id=$1", ch.user); err != nil {
		return emailResult{}, err
	}
	return emailResult{}, nil
}

func (ch emailChallenge) verify(ctx context.Context, tx pgx.Tx, code string) (emailResult, error) {
	if result, err := ch.consumeCode(ctx, tx, code); err != nil || result.status != 0 {
		return result, err
	}
	if err := ch.record(ctx, tx, "otp.player.verified", "account_email_verification_completed"); err != nil {
		return emailResult{}, err
	}
	rank, err := rankProgress(ctx, tx, ch.user, false)
	if err != nil {
		return emailResult{}, err
	}
	user, err := profileUser(ctx, tx, ch.user, rank)
	return emailResult{200, fields{"data": fields{"user": user}}}, err
}

func (ch emailChallenge) record(ctx context.Context, tx pgx.Tx, kind, reason string) error {
	return recordAuthEvent(ctx, tx, kind, ch.user, "player_auth_controller", nil, nil, fields{"email": ch.address, "reason": reason})
}

func recordMail(ctx context.Context, tx pgx.Tx, kind, incident string, user any) error {
	details := fields{"provider_name": "resend", "event_type": kind, "incident_id": incident, "delivery_mailer": "array", "reason": "no_active_email_provider"}
	if user != nil {
		details["user_id"] = user
	}
	return recordAuthEvent(ctx, tx, "email."+kind, user, "email_provider_service", "resend", incident, details)
}

func recordAuthEvent(ctx context.Context, tx pgx.Tx, kind string, user any, source string, provider, incident any, payload fields) error {
	details, err := json.Marshal(payload)
	if err != nil {
		return err
	}
	_, err = tx.Exec(ctx, `WITH audit AS (
    INSERT INTO events(event_id,event_type,user_id,timestamp,event_details,source,provider_name,incident_id,created_at,updated_at)
    VALUES(gen_random_uuid(),$1,$2,now(),$3::json,$4,$5,$6,now(),now()) RETURNING id)
    INSERT INTO event_deliveries(event_id,kind) SELECT id,kind FROM audit CROSS JOIN (VALUES ('broadcast'),('rules')) AS t(kind)`, kind, user, string(details), source, provider, incident)
	return err
}
