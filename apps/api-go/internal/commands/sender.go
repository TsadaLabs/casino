package commands

import (
	"context"
	"fmt"
	"net/http"
	"regexp"
	"strings"
	"unicode/utf8"

	"github.com/jackc/pgx/v5"
)

var senderDomain = regexp.MustCompile(`^(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?\.)+[a-zA-Z]{2,63}$`)
var senderLocal = regexp.MustCompile("^[A-Za-z0-9.!#$%&'*+/=?^_`{|}~-]+$")

func validateSender(w http.ResponseWriter, input fields) (fields, bool) {
	result := fields{}
	for _, item := range []struct {
		key    string
		max    int
		format *regexp.Regexp
	}{
		{"domain", 253, senderDomain}, {"local_part", 64, senderLocal}, {"display_name", 255, nil},
	} {
		raw := input[item.key]
		value, isString := raw.(string)
		value = strings.TrimSpace(value)
		label := "The " + strings.ReplaceAll(item.key, "_", " ") + " field "
		switch {
		case item.format != nil && (raw == nil || isString && value == ""):
			invalid(w, item.key, label+"is required.")
			return nil, false
		case raw != nil && !isString:
			invalid(w, item.key, label+"must be a string.")
			return nil, false
		case utf8.RuneCountInString(value) > item.max:
			invalid(w, item.key, fmt.Sprintf("%smust not be greater than %d characters.", label, item.max))
			return nil, false
		case item.format != nil && !item.format.MatchString(value):
			invalid(w, item.key, label+"format is invalid.")
			return nil, false
		}
		if item.format != nil {
			value = strings.ToLower(value)
		}
		result[item.key] = value
	}
	return result, true
}

// This GET may initialize settings. It only runs in the isolated write pilot.
func ensureSender(ctx context.Context, tx pgx.Tx, display string) error {
	_, err := tx.Exec(ctx, `INSERT INTO settings("group",name,payload,locked,created_at,updated_at)
 SELECT 'mail_sender',v.name,to_json(v.value),false,now(),now() FROM
 (VALUES ('domain','example.com'),('local_part','no-reply'),('display_name',$1::text)) AS v(name,value)
 WHERE NOT EXISTS(SELECT 1 FROM settings s WHERE s."group"='mail_sender' AND s.name=v.name)
 ON CONFLICT ("group",name) DO NOTHING`, display)
	return err
}

func effectiveSender(data fields, fallback string) {
	domain, _ := data["domain"].(string)
	local, _ := data["local_part"].(string)
	domain = strings.ToLower(strings.TrimSpace(domain))
	domain = strings.Trim(strings.TrimPrefix(strings.TrimPrefix(domain, "https://"), "http://"), " /\t\r\n")
	local = strings.ToLower(strings.TrimSpace(local))
	data["from_address"], data["source"] = fallback, "env_fallback"
	if len(domain) <= 253 && len(local) <= 64 && senderDomain.MatchString(domain) && senderLocal.MatchString(local) {
		data["from_address"], data["source"] = local+"@"+domain, "db_settings"
	}
}
