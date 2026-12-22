package commands

import (
	"encoding/json"
	"net"
	"net/http"
	"net/url"
	"strconv"
	"strings"
)

// Browser visits can only record anonymous attribution. The internal bootstrap
// contract (including user association) still requires its internal token.
func (s apiService) visit(w http.ResponseWriter, r *http.Request) {
	w.Header().Set("Cache-Control", "private, no-store")
	if len(s.runtime.TrackingToken) < 32 || s.runtime.PlayerOrigin == "" || r.Header.Get("Origin") != s.runtime.PlayerOrigin {
		send(w, 403, fields{"message": "Forbidden."})
		return
	}
	ip, _, err := net.SplitHostPort(r.RemoteAddr)
	if err != nil {
		fail(w, err)
		return
	}
	raw, err := readJSON(w, r)
	in := visitFields(raw, r, ip)
	if err != nil || in == nil {
		send(w, 422, fields{"message": "Invalid visit."})
		return
	}
	if !validateTracking(w, in) {
		return
	}
	hits, seconds, err := loginBucket(r.Context(), s.main, "visit", ip, 120, 60)
	if err != nil {
		fail(w, err)
		return
	}
	if hits > 120 {
		w.Header().Set("Retry-After", strconv.Itoa(seconds))
		send(w, 429, fields{"message": "Too Many Attempts."})
		return
	}
	s.recordTracking(w, r, in, ticket(32))
}

func visitFields(raw []byte, r *http.Request, ip string) fields {
	var visit struct{ VisitorID, SessionID, Path, Referrer string }
	if json.Unmarshal(raw, &visit) != nil || !strings.HasPrefix(visit.Path, "/") || strings.HasPrefix(visit.Path, "//") {
		return nil
	}
	u, err := url.ParseRequestURI(visit.Path)
	if err != nil || u.Path == "/auth/oauth/callback" {
		return nil
	}
	// Never persist arbitrary query strings, OAuth codes or referrer paths.
	values := u.Query()
	query := map[string]any{}
	clean := url.Values{}
	attr := map[string]any{}
	for field, aliases := range map[string][]string{
		"utmSource": {"utm_source"}, "utmMedium": {"utm_medium"}, "utmCampaign": {"utm_campaign"},
		"utmContent": {"utm_content"}, "utmTerm": {"utm_term"}, "gclid": {"gclid"}, "fbclid": {"fbclid"},
		"ttclid": {"ttclid"}, "msclkid": {"msclkid"}, "affiliateCode": {"aff", "affiliate", "ref"}, "promoCode": {"promo", "promo_code"},
	} {
		attr[field] = nil
		for _, key := range aliases {
			if value := values.Get(key); value != "" {
				attr[field], query[key] = value, value
				clean.Set(key, value)
				break
			}
		}
	}
	u.RawQuery = clean.Encode()
	referrer := ""
	if ref, err := url.Parse(visit.Referrer); err == nil && (ref.Scheme == "http" || ref.Scheme == "https") && ref.Host != "" {
		referrer = ref.Scheme + "://" + ref.Host
	}
	return fields{
		"visitorId": visit.VisitorID, "sessionId": visit.SessionID, "path": u.Path,
		"fullUrl": r.Header.Get("Origin") + u.RequestURI(), "referrer": referrer,
		"query": query, "attribution": attr, "userAgent": r.UserAgent(), "ip": ip,
		"acceptLanguage": r.Header.Get("Accept-Language"), "country": r.Header.Get("CF-IPCountry"), "cfRay": r.Header.Get("CF-Ray"),
	}
}
