package access

import (
	"crypto/rand"
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"errors"
	"github.com/jackc/pgx/v5/pgxpool"
	"log"
	"net/http"
	"regexp"
	"strconv"
	"strings"

	"github.com/jackc/pgx/v5"
)

type Actor struct {
	TokenID  int64
	ID       int64
	Email    *string
	Role     string
	Verified bool
}

// Read-only comparison of Sanctum's bearer-token path. Laravel remains the
// owner of the authentication lifecycle, including last_used_at and events.
func Authenticate(db *pgxpool.Pool, r *http.Request) (Actor, error) {
	var actor Actor
	values := r.Header.Values("Authorization")
	if len(values) != 1 {
		return actor, pgx.ErrNoRows
	}
	scheme, token, ok := strings.Cut(values[0], " ")
	if !ok || !strings.EqualFold(scheme, "Bearer") || token == "" {
		return actor, pgx.ErrNoRows
	}
	var tokenID *int64
	if prefix, secret, found := strings.Cut(token, "|"); found {
		id, err := strconv.ParseInt(prefix, 10, 64)
		if err != nil || id <= 0 || secret == "" || strings.HasPrefix(prefix, "+") {
			return actor, pgx.ErrNoRows
		}
		tokenID = &id
		token = secret
	}
	digest := sha256.Sum256([]byte(token))
	err := db.QueryRow(r.Context(), `SELECT t.id,u.id,u.email,u.role,u.email_verified_at IS NOT NULL
    FROM personal_access_tokens t JOIN users u ON u.id=t.tokenable_id
    WHERE t.tokenable_type='App\Models\User' AND t.token=$1
      AND ($2::bigint IS NULL OR t.id=$2) AND (t.expires_at IS NULL OR t.expires_at>now())`,
		hex.EncodeToString(digest[:]), tokenID).Scan(&actor.TokenID, &actor.ID, &actor.Email, &actor.Role, &actor.Verified)
	return actor, err
}

var countryPattern = regexp.MustCompile("^[A-Za-z]{2}$")

// An entry can remain restricted even if disabled in the signup list.
func CountryDecision(db *pgxpool.Pool, r *http.Request, prefix string) (map[string]any, error) {
	data := map[string]any{"is_allowed": true, "country_code": nil, "error_code": nil, "error_description": nil, "incident_id": nil}
	raw := strings.TrimSpace(r.Header.Get("CF-IPCountry"))
	if !countryPattern.MatchString(raw) {
		log.Print("player.country_resolution.missing_or_invalid_header")
		return data, nil
	}
	code := strings.ToUpper(raw)
	data["country_code"] = code
	var restricted bool
	err := db.QueryRow(r.Context(), "SELECT is_restricted FROM countries WHERE code=$1", code).Scan(&restricted)
	if errors.Is(err, pgx.ErrNoRows) {
		log.Print("player.country_resolution.country_not_found")
	} else if err != nil {
		return nil, err
	}
	if restricted {
		var branding json.RawMessage
		err = db.QueryRow(r.Context(), `SELECT json_object_agg(name,payload)
            FROM settings WHERE "group"='general' AND name IN ('name','square_logo_url')
            HAVING count(*)=2`).Scan(&branding)
		if err != nil {
			return nil, err
		}
		var id [16]byte
		rand.Read(id[:])
		incident := prefix + hex.EncodeToString(id[:])
		log.Printf("public.country_access.blocked_country incident_id=%s country_code=%s", incident, code)
		data["is_allowed"] = false
		data["error_code"] = "country_blocked"
		data["error_description"] = "Service is unavailable in your country."
		data["incident_id"] = incident
		data["branding"] = branding
	}
	return data, nil
}
