package commands

import (
	"context"
	"encoding/json"
	"fmt"
	"strconv"
	"strings"
	"unicode/utf8"

	"github.com/jackc/pgx/v5"
)

var providerResource = catalogResource{"providers", "Provider", []string{
	"name", "display_name", "deposit_description", "withdrawal_description", "display_icon",
	"sort_order", "slug", "type", "is_active", "config",
}}

func unsupportedProvider() error {
	return &catalogError{409, fields{"message": "This provider configuration requires Laravel."}}
}

// Called after the provider row is locked. Reject updates and deletions
// outside the fixture subset without reading credentials into the service.
func checkLocalProvider(ctx context.Context, tx pgx.Tx, id int64) error {
	if runtime, _ := ctx.Value(deliveryContext{}).(*Options); runtime != nil {
		var locked bool
		if err := tx.QueryRow(ctx, "SELECT EXISTS(SELECT 1 FROM provider_credentials WHERE provider_id=$1)", id).Scan(&locked); err != nil {
			return err
		}
		if locked {
			return badCommand(409, "This provider has managed credentials.")
		}
		return nil
	}
	var allowed bool
	err := tx.QueryRow(ctx, `SELECT lower(slug)<>'gamingdbx'
 AND NOT EXISTS(SELECT 1 FROM provider_credentials WHERE provider_id=p.id)
 AND (config IS NULL OR (jsonb_typeof(config::jsonb)='object'
 AND config::jsonb - 'dummy' - 'google_tag'='{}'::jsonb
 AND (NOT(config::jsonb ? 'dummy') OR (
 jsonb_typeof(config::jsonb->'dummy')='object' AND
 (config::jsonb->'dummy')-'mode'-'auto_confirm_deposit'-'auto_confirm_withdrawal'='{}'::jsonb))
 AND (NOT(config::jsonb ? 'google_tag') OR (
 jsonb_typeof(config::jsonb->'google_tag')='object' AND
 (config::jsonb->'google_tag')-'tag_id'='{}'::jsonb))))
 FROM providers p WHERE id=$1`, id).Scan(&allowed)
	if err != nil {
		return err
	}
	if !allowed {
		return unsupportedProvider()
	}
	return nil
}

func providerPatch(ctx context.Context, tx pgx.Tx, id int64, in fields) (fields, error) {
	options, _ := ctx.Value(deliveryContext{}).(*Options)
	patch := fields{}
	if id == 0 {
		patch["sort_order"] = 0
		patch["is_active"] = true
	}
	var v fieldErrors
	for _, key := range providerResource.columns {
		value, present := in[key]
		label := strings.ReplaceAll(key, "_", " ")
		bad := func(reason string) { v.add(key, "The "+label+" field "+reason+".") }
		if str, ok := value.(string); ok {
			value = strings.TrimSpace(str)
			if value == "" {
				value = nil
			}
		}
		required := key == "name" || key == "slug" || key == "type"
		if id == 0 && required && value == nil {
			bad("is required")
			continue
		}
		if !present {
			continue
		}
		switch key {
		case "config":
			cfg, ok := value.(map[string]any)
			if !ok {
				bad("must be an array")
				continue
			}
			if options != nil {
				// Credentials belong to operator configuration. Refuse all private
				// fields even if a client sends a masked value back.
				if _, has := cfg["oauth"]; has || len(cfg) == 0 {
					if len(cfg) > 1 {
						return nil, validationError("config", "Invalid provider configuration.")
					}
					section, _ := cfg["oauth"].(map[string]any)
					for k := range section {
						if k != "provider" && k != "client_id" {
							return nil, validationError("config", "Manage credentials through the operator configuration.")
						}
					}
				} else if err := validateLocalConfig(cfg, &v); err != nil {
					return nil, validationError("config", "Manage credentials through the operator configuration.")
				}
			} else if err := validateLocalConfig(cfg, &v); err != nil {
				return nil, err
			}
			raw, err := json.Marshal(cfg)
			if err != nil {
				return nil, err
			}
			patch[key] = string(raw)
		case "sort_order":
			n, err := strconv.ParseInt(fmt.Sprint(value), 10, 32)
			if err != nil {
				bad("must be an integer")
			} else if n < 0 {
				bad("must be at least 0")
			} else {
				patch[key] = n
			}
		case "is_active":
			active, err := activeFlag(value)
			if value == nil || err != nil {
				bad("must be true or false")
			} else {
				patch[key] = active
			}
		default:
			if value == nil && !required {
				patch[key] = nil
				continue
			}
			str, ok := value.(string)
			if !ok {
				bad("must be a string")
				continue
			}
			if key == "type" {
				switch str {
				case "game", "payment", "kyc", "email", "tracking", "auth", "catalog":
				default:
					v.add(key, "The selected type is invalid.")
				}
			} else {
				limit := 255
				if strings.HasSuffix(key, "_description") {
					limit = 2000
				}
				if utf8.RuneCountInString(str) > limit {
					bad(fmt.Sprintf("must not be greater than %d characters", limit))
				}
			}
			if key == "slug" {
				var exists bool
				if err := tx.QueryRow(ctx, "SELECT EXISTS(SELECT 1 FROM providers WHERE slug=$1 AND id<>$2)", str, id).Scan(&exists); err != nil {
					return nil, err
				}
				if exists {
					v.add(key, "The slug has already been taken.")
				}
			}
			patch[key] = str
		}
	}
	if err := v.err(); err != nil {
		return nil, err
	}
	if options != nil {
		slug, _ := patch["slug"].(string)
		if id != 0 && slug == "" {
			if err := tx.QueryRow(ctx, "SELECT slug FROM providers WHERE id=$1", id).Scan(&slug); err != nil {
				return nil, err
			}
		}
		if slug == "gamingdbx" && patch["is_active"] == true && (options.GamingKey == "" || options.GamingURL == "") {
			return nil, validationError("config.gamingdbx.api_key", "Configure the GamingDBX API key before enabling the provider.")
		}
		if slug == "google-oauth" || slug == "facebook-oauth" {
			name := strings.TrimSuffix(slug, "-oauth")
			client := options.OAuth[name]
			if patch["is_active"] == true && (client.ID == "" || client.Secret == "") {
				return nil, validationError("config.oauth", "OAuth provider is not configured.")
			}
			raw, err := json.Marshal(fields{"oauth": fields{"provider": name, "client_id": client.ID}})
			if err != nil {
				return nil, err
			}
			patch["config"] = string(raw)
		} else if config, ok := in["config"].(map[string]any); ok {
			if _, exists := config["oauth"]; exists {
				return nil, validationError("config", "Invalid provider configuration.")
			}
		}
		return patch, nil
	}
	if slug, _ := patch["slug"].(string); strings.EqualFold(slug, "gamingdbx") {
		if patch["is_active"] == false {
			return nil, unsupportedProvider()
		}
		return nil, validationError("config.gamingdbx.api_key", "Configure the GamingDBX API key before enabling the provider.")
	}
	return patch, nil
}

func validateLocalConfig(cfg map[string]any, v *fieldErrors) error {
	if len(cfg) == 0 {
		return unsupportedProvider()
	}
	for section := range cfg {
		if section != "dummy" && section != "google_tag" {
			return unsupportedProvider()
		}
	}
	if raw, ok := cfg["dummy"]; ok {
		data, ok := raw.(map[string]any)
		if !ok || len(data) == 0 {
			return unsupportedProvider()
		}
		for k := range data {
			if k != "mode" && k != "auto_confirm_deposit" && k != "auto_confirm_withdrawal" {
				return unsupportedProvider()
			}
		}
		for _, k := range []string{"mode", "auto_confirm_deposit", "auto_confirm_withdrawal"} {
			key := "config.dummy." + k
			label := strings.ReplaceAll(key, "_", " ")
			if data[k] == nil {
				v.add(key, "The "+label+" field is required when config.dummy is present.")
			} else if k == "mode" {
				if data[k] != "manual" {
					v.add(key, "The selected config.dummy.mode is invalid.")
				}
			} else if _, err := activeFlag(data[k]); data[k] == "" || err != nil {
				v.add(key, "The "+label+" field must be true or false.")
			}
		}
	}
	if raw, ok := cfg["google_tag"]; ok {
		data, ok := raw.(map[string]any)
		if !ok || len(data) != 1 {
			return unsupportedProvider()
		}
		tag, ok := data["tag_id"]
		if !ok {
			return unsupportedProvider()
		}
		if tag != nil {
			str, ok := tag.(string)
			str = strings.TrimSpace(str)
			switch {
			case !ok:
				return unsupportedProvider()
			case str == "":
				data["tag_id"] = nil
			case len(str) > 128:
				v.add("config.google_tag.tag_id", "The config.google tag.tag id field must not be greater than 128 characters.")
			case !rankCode.MatchString(str):
				v.add("config.google_tag.tag_id", "The config.google tag.tag id field format is invalid.")
			default:
				data["tag_id"] = str
			}
		}
	}
	return nil
}
