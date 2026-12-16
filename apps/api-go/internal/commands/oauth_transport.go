package commands

import (
	"context"
	"encoding/json"
	"github.com/jackc/pgx/v5"
	"io"
	"net/http"
	"net/url"
	"strings"
	"time"
)

type OAuthClient struct{ ID, Secret string }

func (o OAuthClient) profile(ctx context.Context, provider, code, callback string) (string, string, *string, error) {
	client := http.Client{Timeout: 5 * time.Second, CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse }}
	exchange, profile := "https://oauth2.googleapis.com/token", "https://openidconnect.googleapis.com/v1/userinfo"
	if provider == "facebook" {
		exchange = "https://graph.facebook.com/v20.0/oauth/access_token"
		profile = "https://graph.facebook.com/v20.0/me?fields=id,email"
	} else if provider != "google" {
		return "", "", nil, pgx.ErrNoRows
	}
	fetch := func(method, address, body, access string, result any) bool {
		req, e := http.NewRequestWithContext(ctx, method, address, strings.NewReader(body))
		if e != nil {
			return false
		}
		req.Header.Set("Accept", "application/json")
		if body != "" {
			req.Header.Set("Content-Type", "application/x-www-form-urlencoded")
		}
		if access != "" {
			req.Header.Set("Authorization", "Bearer "+access)
		}
		res, e := client.Do(req)
		if e != nil {
			return false
		}
		defer res.Body.Close()
		b, e := io.ReadAll(io.LimitReader(res.Body, 65537))
		return e == nil && res.StatusCode == 200 && len(b) <= 65536 && json.Unmarshal(b, result) == nil
	}
	form := url.Values{"client_id": {o.ID}, "client_secret": {o.Secret}, "grant_type": {"authorization_code"}, "code": {code}, "redirect_uri": {callback}}
	var grant struct {
		Token string `json:"access_token"`
	}
	if !fetch("POST", exchange, form.Encode(), "", &grant) || grant.Token == "" {
		return "", "", nil, pgx.ErrNoRows
	}
	var data struct {
		Sub, ID, Email string
		Verified       bool `json:"email_verified"`
		Picture        *string
	}
	if !fetch("GET", profile, "", grant.Token, &data) {
		return "", "", nil, pgx.ErrNoRows
	}
	if provider == "facebook" {
		return data.ID, data.Email, nil, nil
	}
	if !data.Verified {
		return "", "", nil, pgx.ErrNoRows
	}
	if data.Picture != nil && !strings.HasPrefix(*data.Picture, "https://") {
		data.Picture = nil
	}
	return data.Sub, data.Email, data.Picture, nil
}
