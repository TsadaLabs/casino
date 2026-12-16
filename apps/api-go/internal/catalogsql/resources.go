// Package catalogsql shares the explicit catalog response fields between the
// read server and the isolated write pilot. Visibility filters stay in the caller.
package catalogsql

// Explicit resource projections prevent internal columns leaking into public JSON.
const PublisherFields = "p.id, p.name, p.slug, p.image_url, p.about, p.website_url, p.logo_background_color, p.social_links"
const CategoryFields = "c.id, c.name, c.slug, c.image_url, c.sort_order"
const GameSummary = `
    g.id, g.publisher_id, g.name, g.slug, g.description, g.game_type, g.is_active,
    ARRAY(SELECT row_to_json(img) FROM (
        SELECT i.id, i.is_primary, ARRAY(SELECT row_to_json(variant) FROM (
            SELECT v.id, v.width, v.height, v.url FROM image_variants v
            WHERE v.image_id=i.id ORDER BY v.width, v.height, v.id
        ) variant) AS variants
        FROM images i WHERE i.imageable_type='App\Models\Game' AND i.imageable_id=g.id
        ORDER BY i.is_primary DESC, i.id
    ) img) AS images,
    (SELECT v.url FROM images i JOIN image_variants v ON v.image_id=i.id
        WHERE i.imageable_type='App\Models\Game' AND i.imageable_id=g.id AND i.is_primary
        ORDER BY coalesce(v.width::bigint*v.height,0) DESC, v.width, v.height, v.id LIMIT 1) AS image_url`
const GameFields = GameSummary + `,
    (SELECT row_to_json(pub) FROM (SELECT ` + PublisherFields + `) pub) AS publisher,
    ARRAY(SELECT gc.currency_id FROM game_currency gc WHERE gc.game_id=g.id ORDER BY gc.currency_id) AS currency_ids,
    ARRAY(SELECT row_to_json(currency) FROM (
        SELECT u.id, u.code, u.name, u.symbol, u.precision, u.is_default, u.is_enabled, u.sort_order
        FROM currencies u JOIN game_currency gc ON gc.currency_id=u.id
        WHERE gc.game_id=g.id ORDER BY u.id
    ) currency) AS currencies`
const GameCategories = `,
    ARRAY(SELECT cg.category_id FROM category_game cg WHERE cg.game_id=g.id ORDER BY cg.category_id) AS category_ids,
    ARRAY(SELECT row_to_json(cat) FROM (
        SELECT ` + CategoryFields + ` FROM categories c JOIN category_game cg ON cg.category_id=c.id
        WHERE cg.game_id=g.id ORDER BY c.id
    ) cat) AS categories`

const CategoryGames = `, ARRAY(SELECT row_to_json(game) FROM (
 SELECT ` + GameSummary + `
 FROM games g JOIN category_game cg ON cg.game_id=g.id
 WHERE cg.category_id=c.id ORDER BY g.id
) game) AS games`
const CategoryCount = `, (SELECT count(*) FROM category_game cg WHERE cg.category_id=c.id) AS games_count`
const PublisherCount = `, (SELECT count(*) FROM games g WHERE g.publisher_id=p.id) AS games_count`
const AdminGames = "SELECT " + GameFields + GameCategories + " FROM games g JOIN publishers p ON p.id=g.publisher_id"
