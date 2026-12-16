package readapi

import (
	"encoding/base64"
	"net/http/httptest"
	"strings"
	"testing"
)

func TestLaravelCursorRoundTrip(t *testing.T) {
	for _, key := range []string{"id", "games.id"} {
		for _, next := range []bool{false, true} {
			p := page{key: key}
			token := p.encode(map[string]any{"id": int64(9007199254740993)}, next)
			decoded, err := base64.RawURLEncoding.DecodeString(token)
			if err != nil || !strings.HasPrefix(string(decoded), `{"`+key+`":9007199254740993,"_pointsToNextItems":`) {
				t.Fatalf("unexpected cursor %q", decoded)
			}
			req := httptest.NewRequest("GET", "/api/public/games?cursor="+token, nil)
			got, ok := parsePage(httptest.NewRecorder(), req, 24, key)
			if !ok || got.id == nil || *got.id != 9007199254740993 || got.backwards == next {
				t.Fatalf("cursor round trip failed for %s / next=%t", key, next)
			}
		}
	}
}

func TestRejectInvalidPageSizes(t *testing.T) {
	for _, size := range []string{"-1", "0", "01", "1.5", "bad", "101", "100000000000000000000"} {
		recorder := httptest.NewRecorder()
		req := httptest.NewRequest("GET", "/api/public/games?per_page="+size, nil)
		if _, ok := parsePage(recorder, req, 24, "id"); ok || recorder.Code != 422 {
			t.Errorf("expected 422 for page size %q", size)
		}
	}
}

func TestCompositeCursorRoundTrip(t *testing.T) {
	for _, key := range []string{"sort_order", "is_default", "created_at", "last_transaction_at"} {
		for _, next := range []bool{false, true} {
			row := map[string]any{"id": int64(45), "sort_order": int32(-7), "is_default": true,
				"created_at": "2025-03-10T12:15:17.000000Z", "last_transaction_at": nil}
			encoded := (page{key: key}).encode(row, next)
			req := httptest.NewRequest("GET", "/list?cursor="+encoded, nil)
			p, ok := parsePage(httptest.NewRecorder(), req, 20, key)
			if !ok || p.id == nil || *p.id != 45 || p.backwards == next {
				t.Fatalf("invalid direction or id for %s", key)
			}
			if (key == "sort_order" || key == "is_default") && p.sortOrder != -7 {
				t.Fatalf("sort order lost for %s", key)
			}
			if key == "is_default" && !p.isDefault {
				t.Fatal("default flag lost")
			}
			if key == "created_at" && (p.created == nil || p.created.Format("2006-01-02 15:04:05") != "2025-03-10 12:15:17") {
				t.Fatal("timestamp lost")
			}
			if key == "last_transaction_at" && p.created != nil {
				t.Fatal("null timestamp changed")
			}
		}
	}
}

func TestPlacementKeyCursor(t *testing.T) {
	for _, next := range []bool{false, true} {
		token := (page{key: "key"}).encode(map[string]any{"key": "home_1"}, next)
		req := httptest.NewRequest("GET", "/api/admin/banner-placements?cursor="+token, nil)
		p, ok := parsePage(httptest.NewRecorder(), req, 50, "key")
		if !ok || p.placementKey != "home_1" || p.id != nil || p.backwards == next {
			t.Fatal("invalid placement cursor")
		}
	}
}

func TestCurrencyRouteCursor(t *testing.T) {
	row := map[string]any{"id": int64(9007199254740993), "provider_id": int64(899), "currency_id": int64(9007199254740995), "network_code": "ETH"}
	for _, next := range []bool{false, true} {
		token := (page{key: "network_code"}).encode(row, next)
		req := httptest.NewRequest("GET", "/api/admin/currency-routes?cursor="+token, nil)
		got, ok := parseNamedPage(httptest.NewRecorder(), req, 100, "network_code", "", 200)
		if !ok || got.id == nil || *got.id != row["id"] || got.providerID != row["provider_id"] || got.currencyID != row["currency_id"] || got.network != row["network_code"] || got.backwards == next {
			t.Fatal("currency route cursor did not preserve the complete ordering key")
		}
	}
}
