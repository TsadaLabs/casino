package commands

import (
	"strings"
	"testing"
)

func TestProviderEncryption(t *testing.T) {
	if _, err := ProviderCipher("invalid"); err == nil {
		t.Fatal("accepted invalid master key")
	}
	a, err := ProviderCipher(strings.Repeat("ab", 32))
	if err != nil {
		t.Fatal(err)
	}
	b, err := ProviderCipher(strings.Repeat("cd", 32))
	if err != nil {
		t.Fatal(err)
	}
	p := providerSettings{id: 2, slug: "gamingdbx", base: "https://api.gamingdbx.com/v1/catalog", secret: "synthetic"}
	first := p.seal(a)
	if first == p.seal(a) {
		t.Fatal("reused nonce")
	}
	p.secret = ""
	if p.open(a, first) != nil || p.secret != "synthetic" {
		t.Fatal("credential round trip failed")
	}
	if p.open(b, first) == nil || p.open(a, first[:len(first)-4]) == nil || p.open(nil, first) == nil {
		t.Fatal("accepted invalid credential")
	}
	p.id++
	if p.open(a, first) == nil {
		t.Fatal("cross-provider key accepted")
	}
	p.id--
	p.base = "https://other.example.test"
	if p.open(a, first) == nil {
		t.Fatal("cross-endpoint key accepted")
	}
}
func TestProviderURLs(t *testing.T) {
	for _, raw := range []string{"http://example.test", "https://example.test/?x", "https://user@example.test", "https://example.test/../test", "https://example.test/%2Ftest", "https://example.test/#a"} {
		if _, err := ProviderURL(raw); err == nil {
			t.Fatal("unsafe provider URL accepted")
		}
	}
	const base = "https://api.gamingdbx.com/v1/catalog"
	if got, err := ProviderURL(base + "/"); err != nil || got != base {
		t.Fatal("catalog path lost")
	}
	opts := Options{}
	if !opts.allowsBase("gamingdbx", base) || opts.allowsBase("cpay", base) || opts.allowsBase("gamingdbx", "https://example.test") {
		t.Fatal("invalid provider allowlist")
	}
}
