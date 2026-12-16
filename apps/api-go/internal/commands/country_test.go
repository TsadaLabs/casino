package commands

import (
	"net/http/httptest"
	"testing"
)

func TestCountryPatchPreservesOmittedFields(t *testing.T) {
	patch, ok := countryInput(httptest.NewRecorder(), fields{"phone_code": " ", "is_enabled": "0", "id": 22, "created_at": "invalid"}, false)
	if !ok || len(patch) != 2 || patch["is_enabled"] != false {
		t.Fatal("patch is not limited to writable fields")
	}
	if v, exists := patch["phone_code"]; !exists || v != nil {
		t.Fatal("explicit null was lost")
	}
}

func TestCountryRejectsInvalidInput(t *testing.T) {
	for _, input := range []fields{
		{"code": "12"}, {"phone_code": "123"}, {"is_enabled": "true"}, {"sort_order": 1.5}, {"name": nil}, {"is_restricted": []any{}},
	} {
		w := httptest.NewRecorder()
		if _, ok := countryInput(w, input, false); ok || w.Code != 422 {
			t.Fatal("expected validation failure")
		}
	}
}

func TestLanguageFieldsDoNotAcceptCountryFlags(t *testing.T) {
	patch, ok := referenceInput(httptest.NewRecorder(), fields{
		"code": "EN", "locale": "en-GB", "name": " English ", "native_name": nil,
		"is_restricted": true, "phone_code": "+123",
	}, true, languageKind)
	if !ok || len(patch) != 4 || patch["code"] != "en" || patch["name"] != "English" || patch["locale"] != "en-GB" {
		t.Fatal("language data failed validation or accepted country-only fields")
	}
}

func TestInvalidLanguageLocale(t *testing.T) {
	for _, locale := range []string{"en_GB", "en-gb", "EN", ""} {
		w := httptest.NewRecorder()
		if _, ok := referenceInput(w, fields{"locale": locale}, false, languageKind); ok || w.Code != 422 {
			t.Fatal("expected invalid locale to fail")
		}
	}
}

func TestCurrencyPrecisionAndCode(t *testing.T) {
	for _, n := range []int{-1, 0, 8, 18, 19} {
		w := httptest.NewRecorder()
		in := fields{"code": "c2", "name": "Fixture", "precision": n, "locale": "en"}
		patch, ok := referenceInput(w, in, true, currencyKind)
		if n < 0 || n > 18 {
			if ok || w.Code != 422 {
				t.Fatal("out of range precision accepted")
			}
			continue
		}
		if !ok || patch["code"] != "C2" || patch["precision"] != int32(n) || len(patch) != 3 {
			t.Fatal("unexpected currency normalization")
		}
	}
}
