package runtimeapp

import (
	"bytes"
	"context"
	"encoding/json"
	"io"
	"net/http"
	"os"
	"strings"
	"time"

	"open-casino/api-go/internal/commands"
)

type cpayClient struct {
	base, public, private, password, sign string
	http                                  *http.Client
}

func payoutSubmit(o *commands.Options) commands.Submit {
	if !o.Withdrawals || o.PaymentURL == "" || o.PaymentPublic == "" || len(o.PaymentKey) < 32 {
		return nil
	}
	timeout := o.ProviderTimeout
	if timeout == 0 {
		timeout = 10 * time.Second
	}
	c := &cpayClient{base: o.PaymentURL, public: o.PaymentPublic, private: o.PaymentKey, password: os.Getenv("CASINO_CPAY_PASSWORD"), sign: os.Getenv("CASINO_CPAY_SIGN"),
		http: &http.Client{Timeout: timeout, CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse }}}
	return c.submit
}
func (c *cpayClient) post(ctx context.Context, path, token, key string, body map[string]string, dst any) string {
	data, err := json.Marshal(body)
	if err != nil {
		return "invalid"
	}
	for attempt := 0; attempt < 2; attempt++ {
		if attempt > 0 {
			select {
			case <-ctx.Done():
				return "no_response"
			case <-time.After(250 * time.Millisecond):
			}
		}
		req, err := http.NewRequestWithContext(ctx, "POST", c.base+"/api/public/"+path, bytes.NewReader(data))
		if err != nil {
			return "invalid"
		}
		// The standard transport may otherwise retry POST on a reused
		// connection because Idempotency-Key marks the request replayable.
		// Only the explicit attempt loop may re-send a withdrawal.
		req.GetBody = nil
		req.Header.Set("Accept", "application/json")
		req.Header.Set("Content-Type", "application/json")
		if key != "" {
			req.Header.Set("Authorization", "Bearer "+token)
			req.Header.Set("Idempotency-Key", key)
		}
		res, err := c.http.Do(req)
		if err != nil {
			continue
		}
		b, e := io.ReadAll(io.LimitReader(res.Body, 65537))
		res.Body.Close()
		if e != nil {
			continue
		}
		if res.StatusCode >= 500 || res.StatusCode == 429 {
			if attempt == 0 {
				continue
			}
			return "rejected"
		}
		if res.StatusCode >= 400 {
			return "rejected"
		}
		if res.StatusCode < 200 || res.StatusCode >= 300 || len(b) > 65536 || json.Unmarshal(b, dst) != nil {
			return "invalid"
		}
		return ""
	}
	return "no_response"
}
func (c *cpayClient) submit(ctx context.Context, in commands.Submission) commands.Outcome {
	var login struct{ Token string }
	failure := c.post(ctx, "auth", "", "", map[string]string{"publicKey": c.public, "privateKey": c.private}, &login)
	if failure != "" || strings.TrimSpace(login.Token) == "" {
		return commands.Outcome{State: "rejected"}
	}
	payload := map[string]string{"to": in.Address, "amount": in.Amount, "currencyToken": in.CurrencyToken}
	if in.Comment != "" {
		payload["comment"] = in.Comment
	}
	if c.password != "" {
		payload["password"] = c.password
	}
	if c.sign != "" {
		payload["sign"] = c.sign
	}
	var reply struct {
		Data    struct{ ID string }
		Success *bool
	}
	failure = c.post(ctx, "withdrawal", login.Token, in.Key, payload, &reply)
	if failure != "" {
		return commands.Outcome{State: failure}
	}
	if reply.Success != nil && !*reply.Success {
		return commands.Outcome{State: "rejected"}
	}
	order := strings.TrimSpace(reply.Data.ID)
	if order == "" || len(order) > 191 {
		return commands.Outcome{State: "invalid"}
	}
	return commands.Outcome{State: "processing", Order: order}
}
