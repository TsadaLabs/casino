package catalogsql

const FooterLinks = `SELECT l.id,l.footer_section_id,l.label,l.link_type,l.target,l.sort_order,l.is_active FROM footer_links l`

const FooterSections = `SELECT s.id,s.title,s.sort_order,s.is_active,coalesce((
  SELECT json_agg(links ORDER BY links.sort_order,links.id)
  FROM (` + FooterLinks + ` WHERE l.footer_section_id=s.id) links
 ),'[]'::json) AS links FROM footer_sections s`
