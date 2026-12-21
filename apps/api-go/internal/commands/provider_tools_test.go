package commands

import (
	"encoding/json"
	"testing"
)

func TestPriceSelectionUsesLongestValidSuffixAndExactDecimal(t *testing.T) {
	prices := []any{
		map[string]any{"symbol": "btcusdt", "price": "900719.925474099301"},
		map[string]any{"symbol": "BTCSDT", "price": json.Number("1e-12")},
		map[string]any{"symbol": "BTCUSDT", "price": "0.00e+3"},
		map[string]any{"symbol": "BTCUSDT", "price": "-1"},
		map[string]any{"symbol": "BTCBTC", "price": "1"},
		map[string]any{"symbol": "BTCUSDT", "price": "NaN"},
	}
	b := parseRates(prices, map[string]int64{"BTC": 1, "BTCU": 2, "USDT": 3, "SDT": 4})
	if b.seen != 5 || len(b.price) != 2 || b.base[0] != 1 || b.quote[0] != 3 || b.price[0] != "900719.925474099301" || b.quote[1] != 4 || b.price[1] != "1e-12" {
		t.Fatalf("unexpected batch: %+v", b)
	}
}

func TestCpayNetworkAliases(t *testing.T) {
	for expected, aliases := range map[string][]string{
		"ETH":   {"eth", "ERC20", " ethereum "},
		"BTC":   {"bitcoin", "BTC"},
		"TRON":  {"TRX", "trc20", "tron"},
		"BSC":   {"Bep20", "binancesmartchain", "BSC"},
		"OTHER": {" other "},
	} {
		for _, alias := range aliases {
			if canonicalNetwork(alias) != expected {
				t.Errorf("%s should map to %s", alias, expected)
			}
		}
	}
}

func TestUpdatePreviewRequiresStableVersionsAndVerification(t *testing.T) {
	release := map[string]any{"verified": true, "compatible": true, "version": "v0.10.0", "minimum": "v0.1.0", "private": "excluded"}
	state := fields{"release": release, "current": "v0.2.0", "plan": "fixture"}
	for _, current := range []string{"v0.10.0", "v0.10.1", "v0.2.0-rc", "dev", ""} {
		response := updatePreview(current, true, true, state)
		if response["available"] != false || response["compatible"] != false || response["plan"] != nil {
			t.Errorf("unexpected preview for %q", current)
		}
	}
	release["verified"] = false
	response := updatePreview("v0.2.0", false, true, state)
	if response["available"] != true || response["compatible"] != false || response["plan"] != nil || response["release"].(fields)["private"] != nil {
		t.Error("verification or field filtering was skipped")
	}
}

func TestUpdatePreviewChannels(t *testing.T) {
	const current = "v0.3.0-rc.2"
	release := map[string]any{"verified": true, "compatible": true, "version": "v0.3.0-rc.3", "minimum": "v0.3.0-rc.1"}
	state := fields{"release": release, "current": current}
	for _, channel := range []string{"", "stable", "preview", "bogus"} {
		state["channel"] = channel
		got := updatePreview(current, true, true, state)
		if got["available"] != (channel == "preview") || got["compatible"] != got["available"] || got["can_change_channel"] != (channel == "preview" || channel == "stable") {
			t.Fatal(channel, got)
		}
	}
	state["channel"] = "preview"
	release["verified"] = false
	got := updatePreview(current, false, true, state)
	if got["compatible"] != false || got["can_change_channel"] != false {
		t.Fatal("permissions or verification")
	}
}
