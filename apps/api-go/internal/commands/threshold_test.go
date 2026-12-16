package commands

import "testing"

func TestThresholdMinor(t *testing.T) {
	for _, c := range []struct {
		raw       string
		precision int
		want      int64
		valid     bool
	}{
		{"0", 0, 0, true}, {"0.000001", 6, 1, true}, {"9007199254.740993", 6, 9007199254740993, true},
		{"92233720368547758.07", 2, 9223372036854775807, true}, {"92233720368547758.08", 2, 0, false},
		{"1.000", 2, 0, false}, {"1e2", 2, 0, false}, {"-1", 2, 0, false}, {"1.0", 0, 0, false},
	} {
		got, err := thresholdMinor(c.raw, c.precision)
		if (err == nil) != c.valid || got != c.want {
			t.Errorf("%v got %d err=%v", c, got, err)
		}
	}
}
