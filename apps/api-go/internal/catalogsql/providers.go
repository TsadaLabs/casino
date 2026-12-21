package catalogsql

// Project only known config fields. Never send credential values or raw
// configuration to the HTTP process, including for unexpected nested fields.
const ProviderSelect = `SELECT p.id,p.name,p.display_name,p.deposit_description,
p.withdrawal_description,p.display_icon,p.sort_order,p.slug,p.type,p.is_active,
EXISTS(SELECT 1 FROM provider_credentials pc WHERE pc.provider_id=p.id
 AND pc.value LIKE 'gcm1:%' AND pc.name=CASE p.slug
 WHEN 'gamingdbx' THEN 'api_key' WHEN 'resend' THEN 'api_key'
 WHEN 'slotegrator' THEN 'merchant_key' WHEN 'cpay' THEN 'private_key'
 WHEN 'google-oauth' THEN 'client_secret' WHEN 'facebook-oauth' THEN 'client_secret' END) AS credential_stored,
CASE WHEN p.config IS NULL THEN NULL ELSE COALESCE((
  SELECT jsonb_object_agg(section, fields)
  FROM (
    SELECT section, jsonb_object_agg(k,v) AS fields
    FROM jsonb_each(CASE WHEN jsonb_typeof(p.config::jsonb)='object'
      THEN p.config::jsonb ELSE '{}'::jsonb END) AS config(section,settings)
    CROSS JOIN LATERAL jsonb_each(CASE WHEN jsonb_typeof(settings)='object'
      THEN settings ELSE '{}'::jsonb END) AS fields(k,v)
    WHERE jsonb_typeof(v) IN ('string','number','boolean','null') AND (
      (section IN ('slotegrator','cpay','gamingdbx') AND k IN ('base_url','timeout','verify_ssl'))
      OR (section='slotegrator' AND k='merchant_id')
      OR (section='cpay' AND k='public_key')
      OR (section='oauth' AND k IN ('provider','client_id','redirect_uri','frontend_callback_url'))
      OR (section='dummy' AND k IN ('mode','auto_confirm_deposit','auto_confirm_withdrawal'))
      OR (section='google_tag' AND k='tag_id'))
    GROUP BY section
  ) AS masked
),'[]'::jsonb) END AS config FROM providers p`

// Only public operator defaults cross into the read API.
type ProviderDefault struct {
	Section, Identity, Identifier, Base string
	Configured                          bool
}
type ProviderDefaults map[string]ProviderDefault

func (defaults ProviderDefaults) Apply(row map[string]any) {
	slug, _ := row["slug"].(string)
	d, ok := defaults[slug]
	if !ok {
		return
	}
	config, _ := row["config"].(map[string]any)
	if config == nil {
		config = map[string]any{}
		row["config"] = config
	}
	section, _ := config[d.Section].(map[string]any)
	if section == nil {
		section = map[string]any{}
		config[d.Section] = section
	}
	stored, _ := row["credential_stored"].(bool)
	if !stored {
		if d.Base != "" {
			section["base_url"] = d.Base
		}
		if d.Identifier != "" {
			section[d.Identity] = d.Identifier
		}
	}
	row["credential_configured"] = stored || d.Configured
	if slug == "gamingdbx" {
		section["api_key_configured"] = stored || d.Configured
	}
}
