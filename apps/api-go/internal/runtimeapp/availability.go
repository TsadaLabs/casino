package runtimeapp

import (
	"bytes"
	"io"
	"net/http"
	"net/url"
	"open-casino/api-go/internal/igsp"
	"strings"
)

// Keep the uncached entry check, country notices and logout reachable.
// Admin, provider and internal routes retain their usual access controls.
func playerRoute(path string) bool {
	switch path {
	case "/api/public/country-access", "/api/public/countries", "/api/public/countries/supported", "/api/player/logout":
		return false
	}
	return strings.HasPrefix(path, "/api/public/") || strings.HasPrefix(path, "/api/player/")
}

func permitted(mode string, r *http.Request) bool {
	if mode == "open" {
		return true
	}
	if mode != "draining" || r.Method != "POST" {
		return false
	}
	switch r.URL.Path {
	case "/igsp/v1/wallet":
		raw, e := io.ReadAll(io.LimitReader(r.Body, 8193))
		r.Body.Close()
		if e != nil || len(raw) > 8192 {
			return false
		}
		r.Body = io.NopCloser(bytes.NewReader(raw))
		q, _, ok := igsp.Parse(bytes.NewReader(raw))
		return ok && q.Action != "bet"
	case "/api/hooks/cpay":
		return true
	case "/api/hooks/slotegrator":
		if !strings.HasPrefix(r.Header.Get("Content-Type"), "application/x-www-form-urlencoded") {
			return false
		}
		raw, e := io.ReadAll(io.LimitReader(r.Body, 65537))
		r.Body.Close()
		if e != nil || len(raw) > 65536 {
			return false
		}
		r.Body = io.NopCloser(bytes.NewReader(raw))
		form, e := url.ParseQuery(string(raw))
		if e != nil || len(form["action"]) != 1 {
			return false
		}
		switch form.Get("action") {
		case "balance", "win", "rollback", "refund":
			return true
		}
	}
	return false
}

type statusWriter struct {
	http.ResponseWriter
	code int
}

func (w *statusWriter) WriteHeader(code int) {
	if w.code == 0 {
		w.code = code
		w.ResponseWriter.WriteHeader(code)
	}
}
func (w *statusWriter) Write(b []byte) (int, error) {
	if w.code == 0 {
		w.WriteHeader(200)
	}
	return w.ResponseWriter.Write(b)
}
func (w *statusWriter) Unwrap() http.ResponseWriter { return w.ResponseWriter }
