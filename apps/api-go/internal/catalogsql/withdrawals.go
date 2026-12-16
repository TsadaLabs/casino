package catalogsql

const DefaultCurrency = `SELECT id,code,symbol,precision FROM currencies ORDER BY is_default DESC,sort_order,id LIMIT 1`
const WithdrawalSettings = `WITH currency AS (
    ` + DefaultCurrency + `
   ), settings_data AS (
    SELECT jsonb_object_agg(name,payload) AS cfg FROM settings WHERE "group"='withdrawal'
     AND name IN ('manual_approval_threshold_minor','manual_approval_enabled') HAVING count(*)=2
   ), amounts AS (
    SELECT greatest(0,(cfg->>'manual_approval_threshold_minor')::bigint) AS minor,
     (cfg->>'manual_approval_enabled')::boolean AS enabled FROM settings_data
   ) SELECT json_build_object('manual_approval_enabled',enabled,
     'manual_approval_threshold_minor',minor,
     'manual_approval_threshold_major',trim_scale((minor::text||'e-'||coalesce(c.precision,2))::numeric),
     'default_currency',row_to_json(c)) FROM amounts LEFT JOIN currency c ON true`
