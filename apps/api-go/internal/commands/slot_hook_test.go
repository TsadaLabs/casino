package commands

import (
	"strings"
	"testing"
)

func TestSlotSignedForm(t *testing.T) {
	headers := map[string]string{"X-Nonce": "1", "X-Merchant-Id": "fixture"}
	prefix := "rollback_transactions%5B0%5D"
	raw := prefix + "%5Btransaction_id%5D=a%20b&" + prefix + "%5Baction%5D=win&action=rollback"
	form, signed, err := parseSlotForm(raw, headers)
	want := "X-Merchant-Id=fixture&X-Nonce=1&action=rollback&" + prefix + "%5Btransaction_id%5D=a+b&" + prefix + "%5Baction%5D=win"
	if err != nil || signed != want || len(form.Items) != 1 || form.Items[0]["transaction_id"] != "a b" {
		t.Fatal("nested signature order lost")
	}
	for _, invalid := range []string{"action=win&action=bet", "X-Nonce=bad", "a.b=c", "rollback_transactions[1][action]=win", raw + "&rollback_transactions[0][action]=win", "action=%HH", "x=" + strings.Repeat("x", 192)} {
		if _, _, err := parseSlotForm(invalid, headers); err == nil {
			t.Error("ambiguous form accepted")
		}
	}
}
func TestSlotBalancePrecision(t *testing.T) {
	for _, c := range []struct {
		n         int64
		precision int
		want      string
	}{{0, 2, "0"}, {2, 0, "2"}, {10, 8, "0.0000001"}, {9223372036854775807, 8, "92233720368.54775807"}} {
		if (slotWallet{Precision: c.precision, Balance: c.n}).display().String() != c.want {
			t.Error("balance lost precision")
		}
	}
}

func TestSlotConversionBoundaries(t *testing.T) {
	for _, c := range []struct {
		n        int64
		from, to int
		rate     string
		want     int64
		invalid  bool
	}{
		{1, 2, 2, "0.5", 1, false},
		{1, 2, 2, "0.499999999999", 0, false},
		{9007199254740993, 8, 8, "1.0", 9007199254740993, false},
		{101, 2, 8, "2.000001", 202000101, false},
		{9223372036854775807, 0, 1, "1", 0, true},
		{1, 2, 2, "-1", 0, true},
		{1, 2, 2, "0", 0, true},
	} {
		n, err := slotConvert(c.n, c.from, c.to, c.rate)
		if (err != nil) != c.invalid || (!c.invalid && n != c.want) {
			t.Errorf("conversion %v returned %d, err=%v", c, n, err)
		}
	}
}
