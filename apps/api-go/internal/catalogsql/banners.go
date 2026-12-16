package catalogsql

const isoFormat = `'YYYY-MM-DD"T"HH24:MI:SS.US"Z"'`

const PlacementSelect = `SELECT p.id,p.key,p.label,p.is_active,p.include_in_bootstrap,p.max_items,
  to_char(p.created_at,` + isoFormat + `) AS created_at,to_char(p.updated_at,` + isoFormat + `) AS updated_at
  FROM banner_placements p`

const BannerFields = `b.id,b.title,b.subtitle,b.cta_label,b.image_url,b.mobile_image_url,b.link_type,b.link_target,b.bonus_id,
  (SELECT json_build_object('id',x.id,'code',x.code,'name',x.name,'status',x.status)
   FROM bonuses x WHERE x.id=b.bonus_id AND x.deleted_at IS NULL) AS bonus,
  b.status,b.audience,b.metadata,
  to_char(b.starts_at,` + isoFormat + `) AS starts_at,to_char(b.ends_at,` + isoFormat + `) AS ends_at,
  to_char(b.created_at,` + isoFormat + `) AS created_at,to_char(b.updated_at,` + isoFormat + `) AS updated_at`

// The Laravel list sorts the relationship. Its detail action loads the
// relationship without an explicit order. Use insertion IDs for stable details.
const bannerLinks = `,COALESCE((SELECT json_agg(json_build_object(
 'id',i.id,'placement_id',i.placement_id,'placement_key',p.key,'placement_label',p.label,
 'sort_order',i.sort_order,'is_active',i.is_active,'starts_at',to_char(i.starts_at,` + isoFormat + `),
 'ends_at',to_char(i.ends_at,` + isoFormat + `))`
const bannerFrom = `) FROM banner_placement_items i JOIN banner_placements p ON i.placement_id=p.id
 WHERE i.banner_id=b.id),'[]'::json) AS placements FROM banners b WHERE b.deleted_at IS NULL`

const BannerList = "SELECT " + BannerFields + bannerLinks + " ORDER BY i.sort_order,i.id" + bannerFrom
const BannerDetail = "SELECT " + BannerFields + bannerLinks + " ORDER BY i.id" + bannerFrom + " AND b.id=$1"

const ItemSelect = `SELECT i.id,i.banner_id,i.placement_id,i.sort_order,i.is_active,
 to_char(i.starts_at,` + isoFormat + `) AS starts_at,to_char(i.ends_at,` + isoFormat + `) AS ends_at,
 to_char(i.created_at,` + isoFormat + `) AS created_at,to_char(i.updated_at,` + isoFormat + `) AS updated_at,
 (SELECT row_to_json(banner) FROM (SELECT ` + BannerFields + ` FROM banners b WHERE b.id=i.banner_id AND b.deleted_at IS NULL) banner) AS banner,
 (SELECT row_to_json(placement) FROM (` + PlacementSelect + ` WHERE p.id=i.placement_id) placement) AS placement
 FROM banner_placement_items i`

func BannerOptions() map[string][]string {
	return map[string][]string{
		"status_options":    {"draft", "active", "inactive"},
		"audience_options":  {"all", "guests", "authenticated"},
		"link_type_options": {"none", "internal", "external", "bonus", "game", "category"},
	}
}
