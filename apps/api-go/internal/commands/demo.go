package commands

import (
	"context"
	"crypto/hmac"
	"crypto/rand"
	"crypto/sha1"
	"encoding/hex"
	"encoding/json"
	"io"
	"net/http"
	"net/url"
	"strconv"
	"strings"
	"time"

	"github.com/jackc/pgx/v5"
)

type result struct {
	status                  int
	code, message, redirect string
}

func slotHeaders(form url.Values, key, merchant string) map[string]string {
	var nonce [16]byte
	rand.Read(nonce[:])
	headers := map[string]string{"X-Merchant-Id": merchant, "X-Timestamp": strconv.FormatInt(time.Now().Unix(), 10), "X-Nonce": hex.EncodeToString(nonce[:])}
	for k, v := range headers {
		form.Set(k, v)
	}
	mac := hmac.New(sha1.New, []byte(key))
	mac.Write([]byte(strings.ReplaceAll(form.Encode(), "~", "%7E")))
	headers["X-Sign"] = hex.EncodeToString(mac.Sum(nil))
	return headers
}

func (s apiService) launchProvider(ctx context.Context, uuid string, id int64, in launchRequest, key string) result {
	form := url.Values{
		"session_id": {strconv.FormatInt(id, 10)}, "game_uuid": {uuid},
		"device": {in.Device}, "language": {in.Language}, "return_url": {in.ReturnURL},
	}
	path := "/games/init-demo"
	if in.SessionType == "real" {
		path = "/games/init"
		player := strconv.FormatInt(*in.user, 10)
		form.Set("player_id", player)
		form.Set("player_name", "player-"+player)
		form.Set("currency", in.currency)
		if in.email != nil && *in.email != "" {
			form.Set("email", *in.email)
		}
		if in.ReturnURL == "" {
			form.Del("return_url")
		}
	}
	payload := form.Encode()
	base, merchant := s.runtime.SlotURL, s.runtime.MerchantID
	headers := slotHeaders(form, key, merchant)
	timeout := s.runtime.ProviderTimeout
	if timeout == 0 {
		timeout = 2 * time.Second
	}
	client := http.Client{Timeout: timeout, CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse }}
	failed := result{status: 502, code: "provider_launch_failed", message: "Unable to initialize game session with provider."}
	for attempt := 0; attempt < 3; attempt++ {
		if attempt > 0 {
			select {
			case <-ctx.Done():
				return failed
			case <-time.After(300 * time.Millisecond):
			}
		}
		req, err := http.NewRequestWithContext(ctx, "POST", base+path, strings.NewReader(payload))
		if err != nil {
			return failed
		}
		req.Header.Set("Content-Type", "application/x-www-form-urlencoded")
		for k, v := range headers {
			req.Header.Set(k, v)
		}
		res, err := client.Do(req)
		if err != nil {
			continue
		}
		var body struct {
			URL     string
			Message string
		}
		err = json.NewDecoder(io.LimitReader(res.Body, 8192)).Decode(&body)
		res.Body.Close()
		u, e := url.Parse(body.URL)
		valid := e == nil && u.Scheme == "https" && u.User == nil && s.runtime.LaunchOrigins["https://"+u.Host]

		if res.StatusCode == 200 && err == nil && valid {
			return result{status: 201, redirect: body.URL}
		}
		if attempt == 2 {
			if strings.Contains(strings.ToLower(body.Message), "provider is not enabled for your contract") {
				return result{status: 422, code: "provider_contract_not_enabled", message: "This game provider is not enabled for your contract."}
			}
			if res.StatusCode == 401 || res.StatusCode == 403 {
				return result{status: 502, code: "provider_auth_failed", message: "Game provider authentication failed."}
			}
		}
	}
	return failed
}

func (s apiService) finish(ctx context.Context, id int64, in launchRequest, out result) (string, error) {
	var incident string
	provider := in.provider
	redirect := out.redirect
	if provider == "" {
		provider = "slotegrator"
	} else if provider == rgsSlug {
		redirect = ""
	}
	err := pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
		status := "success"
		events := []string{"game.launch.success"}
		details := fields{"game_id": in.GameID, "currency_id": in.CurrencyID, "session_type": in.SessionType, "session_id": id, "is_authenticated": false, "device": in.Device, "language": in.Language}
		source := "public_session_controller"
		if in.user != nil {
			source = "player_session_controller"
			delete(details, "is_authenticated")
		}
		if out.code == "" && in.user != nil {
			var saved bool
			if err := tx.QueryRow(ctx, "SELECT EXISTS(SELECT FROM player_game_favorites WHERE user_id=$1 AND game_id=$2)", *in.user, in.GameID).Scan(&saved); err != nil {
				return err
			}
			details["is_favorite"] = saved
			switch in.EntryPoint {
			case "favorites", "lobby_favorites", "search", "game_details":
				details["entry_point"] = in.EntryPoint
			}
		}
		if out.code != "" {
			status = "failed"
			events = []string{"game.launch.provider_failure", "game.launch.failed"}
			var currency string
			if err := tx.QueryRow(ctx, "SELECT gen_random_uuid()::text,code FROM currencies WHERE id=$1", in.CurrencyID).Scan(&incident, &currency); err != nil {
				return err
			}
			details["incident_id"] = incident
			details["provider"] = provider
			details["error_code"] = out.code
			details["currency_code"] = currency
			details["user_id"] = in.user
		}
		var updatedID int64
		if err := tx.QueryRow(ctx, `UPDATE game_sessions SET status=$2::varchar,redirect_url=$3,error_code=NULLIF($4,''),
      failed_at=CASE WHEN $2::varchar='failed' THEN now() END,updated_at=now() WHERE id=$1 AND status='pending' RETURNING id`, id, status, redirect, out.code).Scan(&updatedID); err != nil {
			return err
		}
		for _, kind := range events {
			if kind == "game.launch.failed" {
				details["failure_type"] = "provider"
			}
			data, err := json.Marshal(details)
			if err != nil {
				return err
			}
			var eventID int64
			err = tx.QueryRow(ctx, `INSERT INTO events(event_id,event_type,timestamp,event_details,incident_id,error_code,provider_name,source,created_at,updated_at,user_id)
     VALUES(gen_random_uuid(),$1,now(),$2::json,NULLIF($3,''),NULLIF($4,''),$7,$5,now(),now(),$6) RETURNING id`,
				kind, string(data), incident, out.code, source, in.user, provider).Scan(&eventID)
			if err != nil {
				return err
			}
			if _, err = tx.Exec(ctx, `INSERT INTO event_deliveries(event_id,kind) VALUES($1,'broadcast'),($1,'rules')`, eventID); err != nil {
				return err
			}
		}
		return nil
	})
	return incident, err
}
