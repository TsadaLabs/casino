package commands

import (
	"bytes"
	"context"
	"encoding/json"
	"errors"
	"io"
	"net/http"
	"time"
)

// All paths are constants owned by the contract handlers. Never follow
// redirects or use provider URLs from requests or database configuration.
func simulatorList(ctx context.Context, path string, headers map[string]string) ([]any, error) {
	return providerList(ctx, "http://simulator:8090", path, headers)
}
func providerList(ctx context.Context, base, path string, headers map[string]string) ([]any, error) {
	var data []any
	err := providerJSON(ctx, base, http.MethodGet, path, nil, headers, 3, &data)
	if data == nil && err == nil {
		err = errors.New("invalid provider list")
	}
	return data, err
}

func simulatorJSON(ctx context.Context, method, path string, payload []byte, headers map[string]string, attempts int, dest any) error {
	return providerJSON(ctx, "http://simulator:8090", method, path, payload, headers, attempts, dest)
}
func providerJSON(ctx context.Context, base, method, path string, payload []byte, headers map[string]string, attempts int, dest any) error {
	if base == "" {
		return errors.New("provider not configured")
	}
	client := http.Client{Timeout: 2 * time.Second, CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse }}
	for attempt := 0; attempt < attempts; attempt++ {
		if attempt > 0 {
			select {
			case <-ctx.Done():
				return ctx.Err()
			case <-time.After(300 * time.Millisecond):
			}
		}
		req, err := http.NewRequestWithContext(ctx, method, base+path, bytes.NewReader(payload))
		if err != nil {
			return err
		}
		req.Header.Set("Accept", "application/json")
		if len(payload) > 0 {
			req.Header.Set("Content-Type", "application/json")
		}
		for k, v := range headers {
			req.Header.Set(k, v)
		}
		res, err := client.Do(req)
		if err != nil {
			continue
		}
		const limit = 2 << 20
		body, err := io.ReadAll(io.LimitReader(res.Body, limit+1))
		res.Body.Close()
		if err != nil || res.StatusCode >= 400 {
			continue
		}
		if res.StatusCode != 200 || len(body) > limit {
			break
		}
		dec := json.NewDecoder(bytes.NewReader(body))
		dec.UseNumber()
		if dec.Decode(dest) != nil || dec.Decode(new(any)) != io.EOF {
			break
		}
		return nil
	}
	return errors.New("provider response unavailable")
}
