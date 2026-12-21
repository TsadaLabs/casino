package commands

import (
	"context"
	"crypto/aes"
	"crypto/cipher"
	"encoding/base64"
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"net/url"
	"path"
	"strconv"
	"strings"
	"time"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/catalogsql"
)

type integration struct{ kind, section, private, identity string }

var integrations = map[string]integration{
	"gamingdbx":      {"catalog", "gamingdbx", "api_key", ""},
	"slotegrator":    {"game", "slotegrator", "merchant_key", "merchant_id"},
	"cpay":           {"payment", "cpay", "private_key", "public_key"},
	"resend":         {"email", "resend", "api_key", ""},
	"google-oauth":   {"auth", "oauth", "client_secret", "client_id"},
	"facebook-oauth": {"auth", "oauth", "client_secret", "client_id"},
}

const sealedPrefix = "gcm1:"

var unavailableCredential = errors.New("provider credential unavailable")

func ProviderCipher(key string) (cipher.AEAD, error) {
	if key == "" {
		return nil, nil
	}
	raw, err := hex.DecodeString(key)
	defer clear(raw)
	if err != nil || len(raw) != 32 {
		return nil, unavailableCredential
	}
	block, err := aes.NewCipher(raw)
	if err != nil {
		return nil, err
	}
	return cipher.NewGCMWithRandomNonce(block)
}

// Bind every encrypted key to one provider, field and destination. The
// standard library generates a fresh nonce and prepends it to the ciphertext.
type providerSettings struct {
	id                           int64
	slug, base, identity, secret string
	active, stored, legacy       bool
	timeout                      int
}

func (p providerSettings) aad() []byte {
	return []byte(fmt.Sprintf("provider:v1:%d:%s:%s:%q:%q", p.id, p.slug, integrations[p.slug].private, p.base, p.identity))
}
func (p providerSettings) seal(aead cipher.AEAD) string {
	raw := aead.Seal(nil, nil, []byte(p.secret), p.aad())
	return sealedPrefix + base64.StdEncoding.EncodeToString(raw)
}
func (p *providerSettings) open(aead cipher.AEAD, value string) error {
	data, ok := strings.CutPrefix(value, sealedPrefix)
	if !ok || aead == nil {
		return unavailableCredential
	}
	raw, err := base64.StdEncoding.DecodeString(data)
	if err != nil {
		return unavailableCredential
	}
	secret, err := aead.Open(nil, nil, raw, p.aad())
	if err != nil || len(secret) == 0 {
		return unavailableCredential
	}
	p.secret = string(secret)
	clear(secret)
	return nil
}

// Operator URLs may include a provider API path, but never credentials,
// query strings, escaped separators or relative path segments.
func ProviderURL(raw string) (string, error) {
	raw = strings.TrimRight(raw, "/")
	if raw == "" {
		return "", nil
	}
	u, err := url.Parse(raw)
	if err != nil || u.Scheme != "https" || u.Hostname() == "" || u.User != nil || strings.ContainsAny(raw, "?#%\\") || (u.Path != "" && path.Clean(u.Path) != u.Path) {
		return "", errors.New("invalid provider URL")
	}
	return u.String(), nil
}

func (o *Options) defaults(slug string) providerSettings {
	p := providerSettings{slug: slug}
	switch slug {
	case "gamingdbx":
		p.base, p.secret = o.GamingURL, o.GamingKey
	case "slotegrator":
		p.base, p.identity, p.secret = o.SlotURL, o.MerchantID, o.MerchantKey
	case "cpay":
		p.base, p.identity, p.secret = o.PaymentURL, o.PaymentPublic, o.PaymentKey
	case "resend":
		p.secret = o.ResendKey
	case "google-oauth", "facebook-oauth":
		client := o.OAuth[strings.TrimSuffix(slug, "-oauth")]
		p.identity, p.secret = client.ID, client.Secret
	}
	return p
}

func (o *Options) allowsBase(slug, base string) bool {
	if base == "" {
		return false
	}
	if pinned := o.defaults(slug).base; pinned != "" {
		return base == pinned
	}
	switch slug {
	case "gamingdbx":
		return base == "https://api.gamingdbx.com/v1/catalog" || base == "https://api.gamingdbx.com/v2/catalog"
	case "cpay":
		return base == "https://api.cpay.world"
	}
	return false
}
func (p providerSettings) ready() bool {
	spec := integrations[p.slug]
	return p.secret != "" && (spec.identity == "" || p.identity != "") && (spec.kind == "email" || spec.kind == "auth" || p.base != "") && (p.slug != "cpay" || len(p.secret) >= 32)
}

type providerQuery interface {
	QueryRow(context.Context, string, ...any) pgx.Row
}

// Read public settings and the matching ciphertext in a single snapshot.
// A damaged database key must never fall back to a different merchant.
func (o *Options) settings(ctx context.Context, db providerQuery, slug string) (providerSettings, error) {
	spec := integrations[slug]
	p := o.defaults(slug)
	var base, identity string
	var encrypted *string
	err := db.QueryRow(ctx, `SELECT p.id,p.is_active,coalesce(p.config->$2::text->>'base_url',''),
 coalesce(p.config->$2::text->>$3::text,''),pc.value, coalesce(p.config->$2::text->>$4::text,'')<>'',
 CASE WHEN p.config->$2::text->>'timeout' ~ '^[0-9]{1,3}$' THEN (p.config->$2::text->>'timeout')::int ELSE 0 END
 FROM providers p LEFT JOIN provider_credentials pc ON pc.provider_id=p.id AND pc.name=$4
 WHERE p.slug=$1 AND p.type=$5`, slug, spec.section, spec.identity, spec.private, spec.kind).Scan(&p.id, &p.active, &base, &identity, &encrypted, &p.legacy, &p.timeout)
	if errors.Is(err, pgx.ErrNoRows) {
		return providerSettings{slug: slug}, nil
	}
	if err != nil {
		return providerSettings{}, err
	}
	if encrypted == nil {
		if p.secret == "" {
			if p.base == "" && o.allowsBase(slug, base) {
				p.base = base
			}
			if p.identity == "" {
				p.identity = identity
			}
		}
		return p, nil
	}
	// Laravel stores a base64-encoded JSON envelope. Never interpret it as
	// plaintext or silently fall back for an unrecognized/corrupt Go record.
	if slug == "gamingdbx" && strings.HasPrefix(*encrypted, "eyJpdiI6") {
		p.legacy = true
		return p, nil
	}
	if spec.kind != "auth" && spec.kind != "email" && !o.allowsBase(slug, base) {
		return providerSettings{}, unavailableCredential
	}
	p.base, p.identity, p.stored = base, identity, true
	if err = p.open(o.ProviderCipher, *encrypted); err != nil {
		return providerSettings{}, err
	}
	return p, nil
}

// Copy runtime options for this operation. Shared defaults stay immutable.
func (o *Options) WithProvider(ctx context.Context, db providerQuery, slug string) (*Options, error) {
	p, err := o.settings(ctx, db, slug)
	if err != nil {
		return nil, err
	}
	next := *o
	if p.timeout >= 1 && p.timeout <= 120 {
		next.ProviderTimeout = time.Duration(p.timeout) * time.Second
	}
	switch slug {
	case "gamingdbx":
		next.GamingURL, next.GamingKey = p.base, p.secret
	case "slotegrator":
		next.SlotURL, next.MerchantID, next.MerchantKey = p.base, p.identity, p.secret
		if !p.active {
			next.MerchantKey = ""
		}
	case "cpay":
		next.PaymentURL, next.PaymentPublic, next.PaymentKey = p.base, p.identity, p.secret
	}
	return &next, nil
}

// catalogMutation holds the provider row lock until the public settings,
// optional replacement key and response projection have all succeeded.
func (o *Options) editIntegration(ctx context.Context, tx pgx.Tx, id int64, slug string, active bool, in, patch fields) error {
	spec := integrations[slug]
	raw, editing := in["config"]
	if !editing && !active {
		return nil
	}
	cfg, _ := raw.(map[string]any)
	input, ok := cfg[spec.section].(map[string]any)
	if editing && (len(cfg) != 1 || !ok) {
		return validationError("config", "Invalid provider configuration.")
	}
	prefix := "config." + spec.section + "."
	hasURL := spec.kind != "auth" && spec.kind != "email"
	for k, v := range input {
		switch {
		case k == spec.private || (spec.identity != "" && k == spec.identity) || (hasURL && k == "base_url"):
			str, ok := v.(string)
			if v != nil && (!ok || len(str) > 2048 || strings.ContainsAny(str, "\r\n\x00")) {
				return validationError(prefix+k, "Invalid provider setting.")
			}
		case k == "provider" && spec.kind == "auth":
			if v != strings.TrimSuffix(slug, "-oauth") {
				return validationError(prefix+k, "Invalid OAuth provider.")
			}
		case hasURL && k == "timeout":
			// Parsed below before it is added to the public configuration.
		case hasURL && k == "verify_ssl":
			if v != true {
				return validationError(prefix+k, "TLS certificate verification is required.")
			}
		default:
			return validationError("config", "Unknown provider setting.")
		}
	}
	replacement := fieldText(input, spec.private)
	if strings.Trim(replacement, "*") == "" {
		replacement = ""
	}
	p, err := o.settings(ctx, tx, slug)
	if errors.Is(err, unavailableCredential) {
		return badCommand(503, "The stored credential is unavailable. Check the operator encryption key and provider URL.")
	}
	if err != nil {
		return err
	}
	if p.id != id {
		return validationError("type", "Invalid provider type.")
	}
	if !editing && !p.ready() {
		return validationError(prefix+spec.private, "Configure the provider before enabling it.")
	}
	if p.legacy && replacement == "" && (editing || spec.kind == "auth") {
		return validationError(prefix+spec.private, "Re-enter the legacy credential to migrate this provider.")
	}
	if !editing && (spec.kind != "auth" || p.stored) {
		return nil
	}
	public := fields{}
	if hasURL {
		base := strings.TrimRight(fieldText(input, "base_url"), "/")
		if base == "" {
			base = p.base
		}
		if base == "" && slug == "cpay" {
			base = "https://api.cpay.world"
		}
		if base == "" && slug == "gamingdbx" {
			base = "https://api.gamingdbx.com/v1/catalog"
		}
		if !o.allowsBase(slug, base) {
			return validationError(prefix+"base_url", "Use the provider's approved HTTPS API URL. Custom endpoints must match the operator configuration.")
		}
		if p.secret != "" && base != p.base && replacement == "" {
			return validationError(prefix+spec.private, "Enter the key for the new endpoint.")
		}
		p.base = base
		if v, ok := input["timeout"]; ok {
			n, e := strconv.Atoi(fmt.Sprint(v))
			if e != nil || n < 1 || n > 120 {
				return validationError(prefix+"timeout", "Timeout must be between 1 and 120 seconds.")
			}
			p.timeout = n
		}
		if p.timeout < 1 || p.timeout > 120 {
			p.timeout = 10
		}
		public["base_url"], public["timeout"], public["verify_ssl"] = p.base, p.timeout, true
	}
	if spec.kind == "auth" {
		public["provider"] = strings.TrimSuffix(slug, "-oauth")
	}
	if spec.identity != "" {
		identity := fieldText(input, spec.identity)
		if identity == "" {
			identity = p.identity
		}
		if identity == "" || len(identity) > 512 {
			return validationError(prefix+spec.identity, "Enter a valid provider identifier.")
		}
		if p.secret != "" && identity != p.identity && replacement == "" {
			return validationError(prefix+spec.private, "Enter the corresponding secret when changing the provider identifier.")
		}
		p.identity = identity
		public[spec.identity] = identity
	}
	if replacement != "" {
		if o.ProviderCipher == nil {
			return badCommand(503, "The operator must configure CASINO_PROVIDER_MASTER_KEY before saving credentials.")
		}
		p.secret = replacement
		if !p.ready() {
			return validationError(prefix+spec.private, "Invalid or incomplete provider credentials.")
		}
		if slug == "cpay" {
			var pending bool
			if err = tx.QueryRow(ctx, `SELECT EXISTS(SELECT 1 FROM payments WHERE provider_id=$1 AND status IN ('pending','processing'))`, id).Scan(&pending); err != nil {
				return err
			}
			if pending {
				return badCommand(409, "Finish pending CPAY payments before rotating credentials.")
			}
		}
		_, err = tx.Exec(ctx, `INSERT INTO provider_credentials(provider_id,name,value,rotated_at,created_at,updated_at)
  VALUES($1,$2,$3,now(),now(),now()) ON CONFLICT(provider_id,name) DO UPDATE SET value=excluded.value,rotated_at=now(),updated_at=now()`, id, spec.private, p.seal(o.ProviderCipher))
		if err != nil {
			return err
		}
	} else if active && !p.ready() {
		return validationError(prefix+spec.private, "Configure the provider before enabling it.")
	}
	encoded, err := json.Marshal(fields{spec.section: public})
	if err == nil {
		patch["config"] = string(encoded)
	}
	return err
}

func (o *Options) ProviderDefaults() catalogsql.ProviderDefaults {
	public := catalogsql.ProviderDefaults{}
	for slug, spec := range integrations {
		p := o.defaults(slug)
		public[slug] = catalogsql.ProviderDefault{Section: spec.section, Identity: spec.identity, Identifier: p.identity, Base: p.base, Configured: p.ready()}
	}
	return public
}

func (o *Options) deliverCode(ctx context.Context, tx pgx.Tx, channel, address string, code []byte) error {
	if o == nil || o.SendCode == nil {
		return errLoginDelivery
	}
	var key string
	if channel == "email" {
		p, err := o.settings(ctx, tx, "resend")
		if err != nil {
			return err
		}
		if p.active || !p.stored {
			key = p.secret
		}
	}
	return o.SendCode(ctx, channel, address, code, key)
}
