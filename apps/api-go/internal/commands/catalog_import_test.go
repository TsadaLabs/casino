package commands

import (
	"encoding/json"
	"testing"

	"github.com/jackc/pgx/v5/pgxpool"
	"open-casino/api-go/internal/catalogsql"
)

func TestCatalogMetadata(t *testing.T) {
	for input, want := range map[string]string{"slot": "slots", "casino": "casino", "Instant Win": "instant-win", "live-casino": "live-casino", "Scratchcard": "scratchcards"} {
		got, err := catalogCategories(fields{"game_type": input})
		if err != nil || len(got) != 1 || got[0].Code != want {
			t.Fatal(input, got, err)
		}
	}
	if got, err := catalogCategories(fields{"game_type": "slot", "categories": []any{}}); err != nil || len(got) != 0 {
		t.Fatal("explicit empty list")
	}
	if got, err := catalogCategories(fields{"game_type": "unclassified"}); err != nil || len(got) != 0 {
		t.Fatal("unknown type")
	}
	for _, raw := range []string{"//evil.test/id", "javascript:alert(1)", "https://user@cdn.test/x", "data:text/plain,hello"} {
		if catalogURL(raw) != "" {
			t.Fatal("invalid artwork URL accepted")
		}
	}
	if catalogURL("/games/test.webp") != "https://gamingdbx.com/games/test.webp" {
		t.Fatal("relative image")
	}
	if got := catalogCovers(fields{"image_url": "/original", "vertical_image_url": "/vertical"}); len(got) != 1 || got[0].Format != "2:3" {
		t.Fatal("v1 cover priority")
	}
}

func checkCatalogImport(t *testing.T, main *pgxpool.Pool, id int64) {
	t.Helper()
	ctx := t.Context()
	tx, err := main.Begin(ctx)
	if err != nil {
		t.Fatal(err)
	}
	defer tx.Rollback(ctx)
	assert := func(query string, args ...any) {
		t.Helper()
		var ok bool
		if err := tx.QueryRow(ctx, query, args...).Scan(&ok); err != nil || !ok {
			t.Fatal("catalog assertion failed", query, err)
		}
	}
	assert(`SELECT NOT g.is_active AND g.provider_id IS NULL AND g.description='Imported game' AND g.game_type='slot'
 AND p.image_url='https://cdn.test/studio.svg' AND p.about='Studio profile'
 AND p.social_links->>'instagram'='https://social.test/studio'
 AND EXISTS(SELECT FROM gamingdbx_studios s WHERE s.publisher_id=p.id AND s.social_links=p.social_links AND s.source_updated_at IS NOT NULL)
 AND EXISTS(SELECT FROM gamingdbx_games d WHERE d.game_id=g.id AND d.vertical_image_variants->0->>'url'='https://cdn.test/small.webp' AND d.source_updated_at IS NOT NULL)
 AND (SELECT count(*) FROM category_game cg JOIN categories c ON c.id=cg.category_id WHERE cg.game_id=g.id AND c.slug='slots')=1
 AND (SELECT count(*) FROM images WHERE imageable_id=g.id)=2
 AND (SELECT count(*) FROM image_variants)=3
 AND EXISTS(SELECT FROM image_variants WHERE width=300 AND height=450)
 AND NOT EXISTS(SELECT FROM providers WHERE slug='slotegrator' AND is_active)
 FROM games g JOIN publishers p ON p.id=g.publisher_id WHERE g.slug='card'`)
	assert(`SELECT progress_percent=100 AND meta->>'full_import_done'='true' AND NOT(meta ? 'cursor') AND total_items=2 AND meta->>'catalog_categories'='1'
 AND meta->>'matched_games'='1' AND meta->>'with_covers'='1' FROM (`+catalogsql.CatalogRuns+`) r WHERE id=$1`, id)
	var game int64
	err = tx.QueryRow(ctx, `UPDATE games SET name='Local title' WHERE slug='card' RETURNING id`).Scan(&game)
	if err != nil {
		t.Fatal(err)
	}
	if err = setImageURL(ctx, tx, game, "https://local.test/cover"); err != nil {
		t.Fatal(err)
	}
	_, err = tx.Exec(ctx, `WITH c AS (INSERT INTO categories(name,slug) VALUES('Featured','featured') RETURNING id)
 INSERT INTO category_game(category_id,game_id) SELECT id,$1 FROM c`, game)
	if err != nil {
		t.Fatal(err)
	}
	var progress catalogProgress
	apply := func(raw string) {
		t.Helper()
		var row fields
		if err := json.Unmarshal([]byte(raw), &row); err != nil {
			t.Fatal(err)
		}
		if err := applyCatalogItem(ctx, tx, id, "changes", row, &progress); err != nil {
			t.Fatal(err)
		}
	}
	const upsert = `{"resource_type":"game","action":"upsert","data":{"uuid":"00000000-0000-4000-8000-000000000002","studio_uuid":"00000000-0000-4000-8000-000000000001","name":"Remote title","slug":"card","description":"Second","game_type":"live-casino","vertical_image_url":"https://cdn.test/new","categories":[{"code":"live-casino","name":"Live Casino"},{"code":"roulette","name":"Roulette"}]}}`
	apply(upsert)
	assert(`SELECT g.name='Local title' AND g.description='Second' AND g.image_url='https://local.test/cover'
 AND (SELECT array_agg(c.slug::text ORDER BY c.slug) FROM category_game cg JOIN categories c ON c.id=cg.category_id WHERE cg.game_id=g.id)=ARRAY['featured','live-casino','roulette']
 FROM (`+catalogsql.AdminGames+`) g WHERE id=$1`, game)
	_, err = tx.Exec(ctx, `DELETE FROM category_game WHERE category_id IN (SELECT id FROM categories WHERE slug='roulette')`)
	if err != nil {
		t.Fatal(err)
	}
	apply(upsert)
	assert("SELECT count(*)=2 FROM category_game WHERE game_id=$1", game)
	apply(`{"resource_type":"game","action":"delete","resource_uuid":"00000000-0000-4000-8000-000000000002","data":null}`)
	assert("SELECT NOT is_active AND tombstoned_at IS NOT NULL FROM gamingdbx_games WHERE game_id=$1", game)
	apply(upsert)
	assert("SELECT is_active AND tombstoned_at IS NULL FROM gamingdbx_games WHERE game_id=$1", game)
}
