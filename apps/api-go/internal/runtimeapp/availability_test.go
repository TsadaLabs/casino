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
