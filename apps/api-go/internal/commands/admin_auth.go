package commands

import (
	"context"
	"errors"
	"net/http"
	"strings"
	"time"
	"unicode/utf8"

	"github.com/jackc/pgx/v5"
	"golang.org/x/crypto/bcrypt"
)

type adminCredentials struct{ email, password, device, code string }

func (s pilot) adminAuth(w http.ResponseWriter, r *http.Request) {
	w.Header().Set("Cache-Control", "private, no-store")
	action := strings.TrimPrefix(r.URL.Path, "/api/admin/")
	ctx := r.Context()
	var result emailResult
	err := pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
		// This flag is only created by the disposable contract. Clients cannot
		// select demo mode. Hold the flag stable until registration commits.
		var demo bool
		if s.runtime == nil {
			if err := tx.QueryRow(ctx, "SELECT demo FROM contract_admin_profile FOR SHARE").Scan(&demo); err != nil {
				return err
			}
		}
		if action == "register" && !demo {
			result = emailResult{404, fields{"message": ""}}
			return nil
		}
		input, ok := catalogInput(w, r)
		if !ok {
			return nil
		}
		creds, rejection := adminAuthInput(action, input)
		if rejection.status != 0 {
			result = rejection
			return nil
		}
		var err error
		if action == "register" {
			result, err = creds.register(ctx, tx)
		} else {
			result, err = creds.authenticate(ctx, tx, action)
		}
		return err
	})
	if err != nil {
		fail(w, err)
		return
	}
	if result.status != 0 {
		send(w, result.status, result.body)
	}
}

func adminAuthInput(action string, input fields) (adminCredentials, emailResult) {
	var c adminCredentials
	email, ok := input["email"].(string)
	c.email = strings.TrimSpace(email)
	switch {
	case input["email"] == nil || ok && c.email == "":
		return c, loginError("email", "The email field is required.")
	case !ok:
		return c, loginError("email", "The email field must be a string.")
	case !validLoginAddress(c.email):
		return c, loginError("email", "The email field must be a valid email address.")
	}
	if action == "login" || action == "register" {
		c.password, ok = input["password"].(string)
		switch {
		case input["password"] == nil || ok && strings.TrimSpace(c.password) == "":
			return c, loginError("password", "The password field is required.")
		case !ok:
			return c, loginError("password", "The password field must be a string.")
		case action == "register" && utf8.RuneCountInString(c.password) < 8:
			return c, loginError("password", "The password field must be at least 8 characters.")
		case len(c.password) > 72:
			return c, loginError("password", "The password is too long.")
		}
	} else {
		c.email = strings.ToLower(c.email)
	}
	if action == "verify-otp" {
		c.code, ok = input["code"].(string)
		c.code = strings.TrimSpace(c.code)
		switch {
		case input["code"] == nil || ok && c.code == "":
			return c, loginError("code", "The code field is required.")
		case !ok:
			return c, loginError("code", "The code field must be a string.")
		case utf8.RuneCountInString(c.code) != 6:
			return c, loginError("code", "The code field must be 6 characters.")
		}
	}
	if action != "resend-otp" {
		c.device, ok = input["device_name"].(string)
		c.device = strings.TrimSpace(c.device)
		if input["device_name"] != nil && !ok {
			return c, loginError("device_name", "The device name field must be a string.")
		}
		if utf8.RuneCountInString(c.device) > 255 {
			return c, loginError("device_name", "The device name field must not be greater than 255 characters.")
		}
		if c.device == "" {
			c.device = "admin"
			if action == "verify-otp" {
				c.device = "admin-web"
			}
		}
	}
	return c, emailResult{}
}

func (c adminCredentials) register(ctx context.Context, tx pgx.Tx) (emailResult, error) {
	hash, err := bcrypt.GenerateFromPassword([]byte(c.password), bcrypt.DefaultCost)
	if err != nil {
		return emailResult{}, err
	}
	// PHP's password_get_info requires the 2y marker for bcrypt. Go generates
	// the same corrected bcrypt variant with a 2a marker.
	if !strings.HasPrefix(string(hash), "$2a$") {
		return emailResult{}, errors.New("unexpected bcrypt version")
	}
	hash[2] = 'y'
	ch := emailChallenge{address: c.email, purpose: "admin"}
	err = tx.QueryRow(ctx, `INSERT INTO users(email,password,role,created_at,updated_at)
 VALUES($1,$2,'admin',now(),now()) ON CONFLICT(email) DO NOTHING RETURNING id`, c.email, string(hash)).Scan(&ch.user)
	if errors.Is(err, pgx.ErrNoRows) {
		return loginError("email", "The email has already been taken."), nil
	}
	if err != nil {
		return emailResult{}, err
	}
	return ch.issue(ctx, tx, time.Now().Unix())
}

func (ch emailChallenge) adminSent(ctx context.Context, tx pgx.Tx) (emailResult, error) {
	data := fields{"resend_available_in_seconds": 60, "otp_expires_in_seconds": 600}
	result := emailResult{200, fields{"message": "Verification code has been sent.", "data": data}}
	kind := "otp.admin.resend_requested"
	details := fields{"email": ch.address, "resend_count": ch.resends}
	if ch.resends == 0 {
		kind = "otp.admin.requested"
		details = fields{"email": ch.address, "otp_expires_in_seconds": 600, "resend_available_in_seconds": 60}
		data["requires_otp_verification"] = true
		result.status = 201
		result.body["message"] = "Verification code has been sent to your email address."
	}
	return result, recordAuthEvent(ctx, tx, kind, ch.user, "admin_auth_controller", nil, nil, details)
}

func adminOTPResult(result emailResult) emailResult {
	if result.body["error_code"] != nil && result.body["meta"] == nil {
		result.body["meta"] = []any{}
	}
	return result
}

func (c adminCredentials) authenticate(ctx context.Context, tx pgx.Tx, action string) (emailResult, error) {
	ch := emailChallenge{address: c.email, purpose: "admin"}
	var hash string
	var verified bool
	err := tx.QueryRow(ctx, `SELECT id,coalesce(password,''),email_verified_at IS NOT NULL
 FROM users WHERE email=$1 AND role='admin' FOR UPDATE`, c.email).Scan(&ch.user, &hash, &verified)
	if err != nil && !errors.Is(err, pgx.ErrNoRows) {
		return emailResult{}, err
	}
	if action == "login" {
		if err != nil || bcrypt.CompareHashAndPassword([]byte(hash), []byte(c.password)) != nil {
			return loginError("email", "The provided credentials are incorrect."), nil
		}
		if !verified {
			return emailResult{403, fields{"message": "Email verification is required.", "errors": fields{"email": []string{"Please verify your email before signing in."}}}}, nil
		}
		return ch.adminSession(ctx, tx, c.device)
	}
	if err != nil {
		return loginError("email", "The selected email is invalid."), nil
	}
	now := time.Now().Unix()
	if err = ch.load(ctx, tx, now); err != nil {
		return emailResult{}, err
	}
	if action == "resend-otp" {
		if verified {
			return adminOTPResult(emailFailure(409, "email", "OTP_ALREADY_VERIFIED", "Email is already verified.")), nil
		}
		if ch.hash == "" {
			return adminOTPResult(emailFailure(422, "email", "OTP_SESSION_EXPIRED", "Verification session is missing or expired. Please register again.")), nil
		}
		result, err := ch.issue(ctx, tx, now)
		return adminOTPResult(result), err
	}
	if result, err := ch.consumeCode(ctx, tx, c.code); err != nil || result.status != 0 {
		return adminOTPResult(result), err
	}
	if err = recordAuthEvent(ctx, tx, "otp.admin.verified", ch.user, "admin_auth_controller", nil, nil, fields{"email": ch.address}); err != nil {
		return emailResult{}, err
	}
	return ch.adminSession(ctx, tx, c.device)
}

func (ch emailChallenge) adminSession(ctx context.Context, tx pgx.Tx, device string) (emailResult, error) {
	token, err := issueToken(ctx, tx, ch.user, device)
	if err != nil {
		return emailResult{}, err
	}
	return emailResult{200, fields{"data": fields{"token": token, "user": fields{"id": ch.user, "email": ch.address, "role": "admin"}}}}, nil
}
