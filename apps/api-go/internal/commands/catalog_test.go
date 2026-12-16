package commands

import (
	"context"
	"encoding/json"
	"net/http/httptest"
	"strings"
	"testing"
)

func TestSingleDocumentForMutations(t *testing.T) {
	for _, body := range []string{"{} {}", "{}x", strings.Repeat(" ", 16384) + "{}", "{}" + strings.Repeat(" ", 16384)} {
		req := httptest.NewRequest("POST", "/", strings.NewReader(body))
		if _, err := readJSON(httptest.NewRecorder(), req); err == nil {
			t.Fatal("accepted oversized or trailing input")
		}
	}
}

func TestRankThresholdRemainsAnInteger(t *testing.T) {
	patch, err := rankResource.validate(context.Background(), nil, 3, fields{"threshold_xp": json.Number("9007199254740993")})
	if err != nil || patch["threshold_xp"] != int64(9007199254740993) {
		t.Fatal("threshold lost precision")
	}
}

func TestGamePatchDoesNotOverwriteOmittedRelations(t *testing.T) {
	patch, err := gameResource.validate(context.Background(), nil, 1, fields{"is_active": false, "currency_ids": nil, "provider_id": 77})
	ids, cleared := patch["currency_ids"].([]int64)
	if err != nil || len(patch) != 2 || patch["is_active"] != false || !cleared || ids == nil || len(ids) != 0 {
		t.Fatal("partial update changed unrelated fields")
	}
}

func TestBannerLinkChangeChecksStoredTarget(t *testing.T) {
	target := "https://example.test/fixture"
	previous := bannerLink{kind: "external", target: &target}
	if _, err := validateBanner(context.Background(), nil, fields{"link_type": "none"}, previous, false); err == nil {
		t.Fatal("ignored existing link target")
	}
	patch, err := validateBanner(context.Background(), nil, fields{"link_type": "none", "link_target": nil}, previous, false)
	if value, ok := patch["link_target"]; err != nil || !ok || value != nil {
		t.Fatal("explicit null did not clear the target")
	}
}

func TestBannerScheduleUsesInstants(t *testing.T) {
	for _, test := range []struct {
		end   string
		valid bool
	}{
		{"2030-01-01T10:00:00Z", true}, {"2030-01-01T09:59:59Z", false}, {"invalid", false},
	} {
		err := validateSchedule(fields{"starts_at": "2030-01-01T12:00:00+02:00", "ends_at": test.end}, fields{})
		if (err == nil) != test.valid {
			t.Errorf("unexpected result for %q", test.end)
		}
	}
}

func TestBannerRejectsAmbiguousLocales(t *testing.T) {
	if _, err := localizedValues("title", map[string]any{"en": "A", " EN ": "B"}); err == nil {
		t.Fatal("ambiguous locale normalization")
	}
}
