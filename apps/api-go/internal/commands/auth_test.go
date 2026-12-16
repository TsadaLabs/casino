package commands

import (
	"encoding/json"
	"strings"
	"testing"
)

func TestPasswordlessRegistrationRequiresExplicitConsent(t *testing.T) {
	for _, terms := range []any{nil, false, "0", json.Number("0"), "false", []string{"yes"}, map[string]any{"accepted": true}} {
		_, _, rejection := loginInput("start", fields{"intent": "register", "identifier": "user@example.test", "terms_accepted": terms})
		if rejection.status != 422 || rejection.body["errors"].(fields)["terms_accepted"] == nil {
			t.Fatal("registration accepted missing or invalid consent")
		}
	}
	for _, terms := range []any{true, "on", "true", "1", "yes", json.Number("1")} {
		ch, _, rejection := loginInput("start", fields{"intent": "register", "identifier": "user@example.test", "terms_accepted": terms})
		if rejection.status != 0 || ch.device != "player" {
			t.Fatal("valid consent rejected")
		}
	}
}

func TestPasswordlessCodeValidation(t *testing.T) {
	const id = "00000000-0000-4000-8000-000000000001"
	for _, input := range []any{"000123", json.Number("123456")} {
		_, code, rejection := loginInput("verify", fields{"challenge_id": id, "code": input})
		if rejection.status != 0 || len(code) != 6 {
			t.Fatal("valid six-digit input rejected")
		}
	}
	for _, input := range []any{nil, "12345", "1234567", "abcdef", true, []any{"123456"}, json.Number("1.23456")} {
		_, _, rejection := loginInput("verify", fields{"challenge_id": id, "code": input})
		if rejection.status != 422 {
			t.Fatal("invalid code accepted")
		}
	}
}

func TestLoginIdentifierNormalization(t *testing.T) {
	for _, raw := range []string{"0801 234 5678", "+234 (801) 234-5678", "8012345678"} {
		if loginPhone(raw) != "+2348012345678" {
			t.Fatal("phone forms differed")
		}
	}
	for _, raw := range []string{"0801234567", "080123456789", "06012345678", "+23408012345678", ""} {
		if loginPhone(raw) != "" {
			t.Fatal("invalid phone accepted")
		}
	}
	for _, raw := range []string{"a..b@example.test", "u@-example.test", "@example.test", "u@example.test\n", "u@a@b.test", strings.Repeat("x", 65) + "@example.test"} {
		if validLoginAddress(raw) {
			t.Fatal("invalid address accepted")
		}
	}
	if !validLoginAddress("user+login@example.test") {
		t.Fatal("plus addressing rejected")
	}
}

func TestAdminPasswordBoundaries(t *testing.T) {
	for _, password := range []string{strings.Repeat("a", 7), strings.Repeat("a", 73), strings.Repeat("é", 37)} {
		_, err := adminAuthInput("register", fields{"email": "admin@example.test", "password": password})
		if err.status != 422 {
			t.Fatal("invalid registration accepted")
		}
	}
	for _, password := range []string{strings.Repeat("é", 8), strings.Repeat("a", 72), "  spaces preserved  "} {
		c, err := adminAuthInput("register", fields{"email": "admin@example.test", "password": password})
		if err.status != 0 || c.password != password {
			t.Fatal("password rejected or changed")
		}
	}
}
