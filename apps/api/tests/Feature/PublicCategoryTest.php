<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Game;
use App\Models\Publisher;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class PublicCategoryTest extends CatalogTestCase
{
    public function test_index_returns_cursor_paginated_categories(): void
    {
        Category::factory()->count(5)->create();

        $firstPageResponse = $this->getJson('/api/public/categories?per_page=2');

        $firstPageResponse->assertOk();
        $firstPageResponse->assertJsonCount(2, 'data');
        $firstPageResponse->assertJsonStructure([
            'data' => [
                '*' => ['id', 'name', 'slug', 'image_url'],
            ],
            'links' => ['first', 'last', 'prev', 'next'],
            'meta' => ['path', 'per_page', 'next_cursor', 'prev_cursor'],
        ]);

        $nextCursor = $firstPageResponse->json('meta.next_cursor');

        $this->assertNotNull($nextCursor);

        $firstPageIds = collect($firstPageResponse->json('data'))->pluck('id')->all();

        $secondPageResponse = $this->getJson('/api/public/categories?per_page=2&cursor='.urlencode((string) $nextCursor));

        $secondPageResponse->assertOk();
        $secondPageResponse->assertJsonCount(2, 'data');

        $secondPageIds = collect($secondPageResponse->json('data'))->pluck('id')->all();

        $this->assertEmpty(array_intersect($firstPageIds, $secondPageIds));
    }

    public function test_show_returns_category_by_slug(): void
    {
        $category = Category::factory()->create([
            'slug' => 'slots-category',
        ]);

        $response = $this->getJson('/api/public/categories/slots-category');

        $response->assertOk();
        $response->assertJsonPath('data.id', $category->id);
        $response->assertJsonPath('data.slug', 'slots-category');
    }

    public function test_show_returns_not_found_for_unknown_category_slug(): void
    {
        $response = $this->getJson('/api/public/categories/unknown-slug');

        $response->assertNotFound();
    }

    public function test_games_returns_cursor_paginated_games_for_category_slug(): void
    {
        $category = Category::factory()->create([
            'slug' => 'slots-category',
        ]);

        $otherCategory = Category::factory()->create();

        $publisher = Publisher::factory()->create();

        $categoryGames = Game::factory()->count(5)->create([
            'publisher_id' => $publisher->id,
        ]);

        $otherCategoryGames = Game::factory()->count(3)->create([
            'publisher_id' => $publisher->id,
        ]);

        $category->games()->attach($categoryGames->pluck('id')->all());
        $otherCategory->games()->attach($otherCategoryGames->pluck('id')->all());

        $firstPageResponse = $this->getJson('/api/public/categories/slots-category/games?per_page=2');

        $firstPageResponse->assertOk();
        $firstPageResponse->assertJsonCount(2, 'data');
        $firstPageResponse->assertJsonStructure([
            'data' => [
                '*' => ['id', 'publisher_id', 'name', 'slug', 'image_url'],
            ],
            'links' => ['first', 'last', 'prev', 'next'],
            'meta' => ['path', 'per_page', 'next_cursor', 'prev_cursor'],
        ]);

        $categoryGameIds = $categoryGames->pluck('id')->all();

        $this->assertTrue(
            collect($firstPageResponse->json('data'))
                ->pluck('id')
                ->every(fn ($id) => in_array($id, $categoryGameIds, true))
        );

        $nextCursor = $firstPageResponse->json('meta.next_cursor');

        $this->assertNotNull($nextCursor);

        $secondPageResponse = $this->getJson('/api/public/categories/slots-category/games?per_page=2&cursor='.urlencode((string) $nextCursor));

        $secondPageResponse->assertOk();
        $secondPageResponse->assertJsonCount(2, 'data');

        $prev = $secondPageResponse->json('meta.prev_cursor');
        $this->assertNotNull($prev);
        $back = $this->getJson('/api/public/categories/slots-category/games?per_page=2&cursor='.urlencode($prev));
        $back->assertOk()->assertJsonPath('meta.prev_cursor', null);
        $this->assertSame($firstPageResponse->json('data'), $back->json('data'));

        $this->assertTrue(
            collect($secondPageResponse->json('data'))
                ->pluck('id')
                ->every(fn ($id) => in_array($id, $categoryGameIds, true))
        );
    }

    public function test_games_returns_not_found_for_unknown_category_slug(): void
    {
        $response = $this->getJson('/api/public/categories/unknown-slug/games');

        $response->assertNotFound();
    }
}
