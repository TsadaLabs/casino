package version

import (
	"regexp"
	"strconv"
	"strings"
)

var Pattern = regexp.MustCompile(`^v(0|[1-9][0-9]{0,8})\.(0|[1-9][0-9]{0,8})\.(0|[1-9][0-9]{0,8})(?:-rc\.([1-9][0-9]{0,5}))?$`)

const (
	Stable  = "stable"
	Preview = "preview"
)

func ValidChannel(channel string) bool { return channel == Stable || channel == Preview }

func Allowed(channel, tag string) bool {
	return Pattern.MatchString(tag) && (channel == Preview || channel == Stable && !strings.Contains(tag, "-"))
}

func Newer(a, b string) bool {
	x, y := Pattern.FindStringSubmatch(a), Pattern.FindStringSubmatch(b)
	if x == nil || y == nil {
		return false
	}
	for i := 1; i <= 4; i++ {
		if x[i] == y[i] {
			continue
		}
		if x[i] == "" || y[i] == "" {
			return x[i] == ""
		}
		left, _ := strconv.Atoi(x[i])
		right, _ := strconv.Atoi(y[i])
		return left > right
	}
	return false
}
