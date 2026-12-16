package ledger

import (
	"math"
	"testing"
)

func TestIntegerBoundaries(t *testing.T) {
	for _, c := range []struct {
		before, amount int64
		direction      string
		want           int64
		err            error
	}{
		{math.MaxInt64, 1, "credit", 0, ErrOverflow},
		{math.MaxInt64 - 1, 1, "credit", math.MaxInt64, nil},
		{100, 100, "debit", 0, nil}, {100, 101, "debit", 0, ErrInsufficient},
		{100, -1, "debit", 0, ErrInvalid}, {100, 0, "credit", 0, ErrInvalid}, {1, 1, "unknown", 0, ErrInvalid},
	} {
		if got, err := balanceAfter(c.before, c.amount, c.direction); got != c.want || err != c.err {
			t.Errorf("%v got %d %v", c, got, err)
		}
	}
}
func TestScopeSeparation(t *testing.T) {
	p := Posting{WalletID: 1, UserID: 1, CurrencyID: 1, Key: "fixture", Amount: 10, Scope: "bonus", Kind: "bonus_issue", WalletType: "funds"}
	if _, err := p.direction(); err != ErrInvalid {
		t.Fatal("bonus credit accepted for funds")
	}
	p.WalletType = "bonus"
	if dir, err := p.direction(); dir != "credit" || err != nil {
		t.Fatal("expected bonus credit")
	}
	p.Scope = "cash"
	if _, err := p.direction(); err != ErrInvalid {
		t.Fatal("cash posting accepted for bonus")
	}
}

func TestInvalidPostingFailsBeforeUsingTheTransaction(t *testing.T) {
	valid := Posting{WalletID: 1, UserID: 1, CurrencyID: 1, WalletType: "funds", Amount: 10, Kind: "deposit", Scope: "cash", Key: "fixture"}
	id := int64(4)
	reference := "fixture"
	for name, change := range map[string]func(*Posting){
		"blank key":          func(p *Posting) { p.Key = "   " },
		"no currency":        func(p *Posting) { p.CurrencyID = 0 },
		"no owner":           func(p *Posting) { p.UserID = 0 },
		"no wallet":          func(p *Posting) { p.WalletID = 0 },
		"no reference id":    func(p *Posting) { p.ReferenceType = &reference },
		"no reference type":  func(p *Posting) { p.ReferenceID = &id },
		"invalid direction":  func(p *Posting) { p.Kind = "unknown" },
		"nonpositive amount": func(p *Posting) { p.Amount = 0 },
		"unsupported scope":  func(p *Posting) { p.Scope = "game" },
	} {
		t.Run(name, func(t *testing.T) {
			p := valid
			change(&p)
			if _, err := p.direction(); err != ErrInvalid {
				t.Fatal("invalid posting passed validation")
			}
		})
	}
	if _, err := Post(t.Context(), nil, valid, nil); err != ErrInvalid {
		t.Fatal("accepted posting without an audit recorder")
	}
}
