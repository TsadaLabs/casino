package runtimeapp

import (
	"net/http/httptest"
	"strings"
	"testing"
)

func TestDraining(t *testing.T) {
	for _, test := range []struct {
		path, body string
		allow      bool
	}{
		{"/api/hooks/cpay", "", true}, {"/api/hooks/slotegrator", "action=win", true},
		{"/api/hooks/slotegrator", "action=refund", true}, {"/api/hooks/slotegrator", "action=rollback", true},
		{"/api/hooks/slotegrator", "action=bet", false}, {"/api/hooks/slotegrator", "action=refund&action=bet", false},
		{"/api/player/withdrawal-requests", "", false}, {"/api/admin/login", "", false},
	} {
		r := httptest.NewRequest("POST", test.path, strings.NewReader(test.body))
		r.Header.Set("Content-Type", "application/x-www-form-urlencoded")
		if !permitted("open", r) || permitted("closed", r) || permitted("draining", r) != test.allow {
			t.Errorf("%+v", test)
		}
	}
}

func TestPlayerRoute(t *testing.T) {
	for _, path := range []string{"/api/public/home", "/api/public/sessions", "/api/player/sessions", "/api/player/auth/start", "/api/player/wallets"} {
		if !playerRoute(path) {
			t.Error(path)
		}
	}
	for _, path := range []string{"/api/admin/login", "/api/admin/settings/maintenance", "/api/public/country-access", "/api/public/countries/supported", "/api/player/logout", "/api/hooks/cpay", "/igsp/v1/wallet"} {
		if playerRoute(path) {
			t.Error(path)
		}
	}
}
