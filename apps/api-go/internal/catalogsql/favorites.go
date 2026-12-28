package catalogsql

// Keep saves, membership checks and the list consistent. $2 is the configured
// operator and $3 the request country. Launch still checks the chosen mode and currency.
const FavoriteVisible = `g.is_active
 AND (g.provider_id IS NULL OR EXISTS (
    SELECT FROM providers pr WHERE pr.id=g.provider_id AND pr.is_active
    AND (pr.slug<>'tsada-rgs' OR EXISTS (
        SELECT FROM igsp_games i WHERE i.game_id=g.id AND i.provider_id=pr.id
        AND i.available AND i.operator=$2 AND $3::text ~ '^[A-Z]{2}$'
        AND NOT (i.card->'restricted_countries' ? $3::text)
    ))
 ))`
