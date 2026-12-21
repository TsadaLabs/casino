package access

import (
	"errors"
	"net/http/httptest"
	"strings"
	"testing"

	"github.com/jackc/pgx/v5"
)

func TestInvalidAuthorizationIsRejectedBeforeDatabaseLookup(t *testing.T) {
	for _, values := range [][]string{nil, {"Basic fixture"}, {"Bearer "}, {"Bearer |fixture"}, {"Bearer +1|fixture"}, {"Bearer 0|fixture"}, {"Bearer 2|"}, {"Bearer " + strings.Repeat("a", 43)}, {"Bearer " + strings.Repeat("!", 43)}, {"Bearer 1|" + strings.Repeat("x", 40)}, {"Bearer 1|fixture", "Bearer 2|other"}} {
		req := httptest.NewRequest("GET", "/api/admin/me", nil)
		for _, value := range values {
			req.Header.Add("Authorization", value)
		}
		actor, err := Authenticate(nil, req)
		if !errors.Is(err, pgx.ErrNoRows) || actor.ID != 0 {
			t.Fatal("unexpected authenticated actor")
		}
	}
}
