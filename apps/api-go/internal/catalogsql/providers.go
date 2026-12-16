package catalogsql

// Project only known config fields. Never send credential values or raw
// configuration to the HTTP process, including for unexpected nested fields.
const ProviderSelect = `SELECT p.id,p.name,p.display_name,p.deposit_description,
p.withdrawal_description,p.display_icon,p.sort_order,p.slug,p.type,p.is_active,
CASE WHEN p.config IS NULL THEN NULL ELSE COALESCE((
  SELECT jsonb_object_agg(section, fields || CASE WHEN section='gamingdbx'
    THEN jsonb_build_object('api_key_configured',EXISTS(
      SELECT 1 FROM provider_credentials pc WHERE pc.provider_id=p.id AND pc.name='api_key'
    )) ELSE '{}'::jsonb END)
  FROM (
    SELECT section, jsonb_object_agg(k, CASE
      WHEN (section,k) IN (('slotegrator','merchant_key'),('oauth','client_secret'),('cpay','private_key'))
        THEN to_jsonb('********'::text)
      WHEN (section,k)=('resend','api_key') THEN to_jsonb(repeat('*',20))
      ELSE v END) AS fields
    FROM jsonb_each(CASE WHEN jsonb_typeof(p.config::jsonb)='object'
      THEN p.config::jsonb ELSE '{}'::jsonb END) AS config(section,settings)
    CROSS JOIN LATERAL jsonb_each(CASE WHEN jsonb_typeof(settings)='object'
      THEN settings ELSE '{}'::jsonb END) AS fields(k,v)
    WHERE jsonb_typeof(v) IN ('string','number','boolean','null') AND (
      (section IN ('slotegrator','cpay','gamingdbx') AND k IN ('base_url','timeout','verify_ssl'))
      OR (section='slotegrator' AND k IN ('merchant_id','merchant_key'))
      OR (section='cpay' AND k IN ('public_key','private_key'))
      OR (section='resend' AND k='api_key')
      OR (section='oauth' AND k IN ('provider','client_id','client_secret','redirect_uri','frontend_callback_url'))
      OR (section='dummy' AND k IN ('mode','auto_confirm_deposit','auto_confirm_withdrawal'))
      OR (section='google_tag' AND k='tag_id'))
    GROUP BY section
  ) AS masked
),'[]'::jsonb) END AS config FROM providers p`
