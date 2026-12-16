package commands

import "testing"

func TestApprovalValue(t *testing.T) {
	for _, c := range []struct {
		n        int64
		from, to int
		rate     string
		inverse  bool
		want     string
	}{
		{1000000, 8, 2, "80000", false, "80000"}, {1000000, 8, 2, "0.0000125", true, "80000"},
		{49999999, 8, 2, "1000", false, "49999999/1000"}, {50000000, 8, 2, "1000", false, "50000"},
		{50000001, 8, 2, "1000", false, "50000001/1000"}, {9223372036854775807, 8, 8, "1", false, "9223372036854775807"},
		{1, 2, 2, "0", true, ""}, {1, 2, 2, "-1", false, ""}, {1, 2, 2, "", false, ""},
	} {
		v, ok := approvalValue(c.n, c.from, c.to, c.rate, c.inverse)
		if ok != (c.want != "") || ok && v.RatString() != c.want {
			t.Errorf("%+v => %v", c, v)
		}
	}
}
