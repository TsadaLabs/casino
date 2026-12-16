<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Currency;
use App\Models\Game;
use App\Models\Publisher;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class PublicGamesTest extends CatalogTestCase
{
    public function test_show_returns_game_by_slug(): void
    {
        $publisher = Publisher::factory()->create();
        $currency = Currency::factory()->create(['code' => 'USD', 'name' => 'US Dollar']);
        $category = Category::factory()->create(['name' => 'Slots', 'slug' => 'slots']);

        $game = Game::factory()->withImage('https://cdn.example.test/sweet-bonanza.webp')->create([
            'publisher_id' => $publisher->id,
            'slug' => 'sweet-bonanza',
        ]);
        $game->currencies()->sync([$currency->id]);
        $game->categories()->sync([$category->id]);

        $response = $this->getJson('/api/public/games/sweet-bonanza');

        $response->assertOk();
        $response->assertJsonPath('data.id', $game->id);
        $response->assertJsonPath('data.slug', 'sweet-bonanza');
        $response->assertJsonPath('data.categories.0.id', $category->id);
        $response->assertJsonPath('data.categories.0.slug', 'slots');
        $response->assertJsonPath('data.currencies.0.id', $currency->id);
        $response->assertJsonPath('data.currencies.0.code', 'USD');
        $response->assertJsonPath('data.images.0.is_primary', true);
        $response->assertJsonPath('data.images.0.variants.0.url', 'https://cdn.example.test/sweet-bonanza.webp');
        $response->assertJsonPath('data.image_url', 'https://cdn.example.test/sweet-bonanza.webp');
    }

    public function test_show_returns_not_found_for_unknown_game_slug(): void
    {
        $response = $this->getJson('/api/public/games/unknown-slug');

        $response->assertNotFound();
    }

    public function test_index_returns_cursor_paginated_games(): void
    {
        $publisher = Publisher::factory()->create();
        $currency = Currency::factory()->create();

        $games = Game::factory()->count(5)->create([
            'publisher_id' => $publisher->id,
        ]);

        foreach ($games as $game) {
            $game->currencies()->sync([$currency->id]);
        }

        $firstPageResponse = $this->getJson('/api/public/games?per_page=2');

        $firstPageResponse->assertOk();
        $firstPageResponse->assertJsonCount(2, 'data');
        $firstPageResponse->assertJsonStructure([
            'data' => [
                '*' => ['id', 'publisher_id', 'name', 'slug', 'image_url', 'images', 'currency_ids', 'currencies'],
            ],
            'links' => ['first', 'last', 'prev', 'next'],
            'meta' => ['path', 'per_page', 'next_cursor', 'prev_cursor'],
        ]);

        $nextCursor = $firstPageResponse->json('meta.next_cursor');

        $this->assertNotNull($nextCursor);

        $firstPageIds = collect($firstPageResponse->json('data'))->pluck('id')->all();

        $secondPageResponse = $this->getJson('/api/public/games?per_page=2&cursor='.urlencode((string) $nextCursor));

        $secondPageResponse->assertOk();
        $secondPageResponse->assertJsonCount(2, 'data');

        $secondPageIds = collect($secondPageResponse->json('data'))->pluck('id')->all();

        $this->assertEmpty(array_intersect($firstPageIds, $secondPageIds));
    }

    public function test_index_filters_games_by_partial_game_name(): void
    {
        $publisher = Publisher::factory()->create();

        $matchingGame = Game::factory()->create([
            'publisher_id' => $publisher->id,
            'name' => 'Mega Joker Deluxe',
        ]);

        Game::factory()->create([
            'publisher_id' => $publisher->id,
            'name' => 'Book of Ra',
        ]);

        $response = $this->getJson('/api/public/games?search=joker');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $matchingGame->id);
    }

    public function test_index_filters_games_by_partial_publisher_name(): void
    {
        $matchingPublisher = Publisher::factory()->create([
            'name' => 'Pragmatic Play',
        ]);

        $otherPublisher = Publisher::factory()->create([
            'name' => 'Evolution',
        ]);

        $matchingGame = Game::factory()->create([
            'publisher_id' => $matchingPublisher->id,
            'name' => 'Sweet Bonanza',
        ]);

        Game::factory()->create([
            'publisher_id' => $otherPublisher->id,
            'name' => 'Crazy Time',
        ]);

        $response = $this->getJson('/api/public/games?search=prag');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $matchingGame->id);
    }

    public function test_inactive_games_are_absent_from_all_public_catalog_routes(): void
    {
        $publisher = Publisher::factory()->create();
        $category = Category::factory()->create();
        $game = Game::factory()->create(['publisher_id' => $publisher->id, 'is_active' => false]);
        $category->games()->attach($game);

        $this->getJson('/api/public/games')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/public/games/'.$game->slug)->assertNotFound();
        $this->getJson('/api/public/categories/'.$category->slug.'/games')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/public/publishers/'.$publisher->slug.'/games')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_invalid_parameters_return_validation_errors(): void
    {
        foreach (['0', '101', 'bad'] as $value) {
            $this->getJson('/api/public/games?per_page='.$value)
                ->assertUnprocessable()->assertJsonValidationErrors('per_page');
        }

        $this->getJson('/api/public/games?search='.str_repeat('x', 256))
            ->assertUnprocessable()->assertJsonValidationErrors('search');
    }

    public function test_paging_back_returns_the_first_games_in_original_order(): void
    {
        $games = Game::factory()->count(3)->create();
        $uri = '/api/public/games?per_page=2';
        $first = $this->getJson($uri)->assertOk();
        $second = $this->getJson($uri.'&cursor='.$first->json('meta.next_cursor'))->assertOk();
        $second->assertJsonPath('meta.next_cursor', null)->assertJsonCount(1, 'data');
        $back = $this->getJson($uri.'&cursor='.$second->json('meta.prev_cursor'))->assertOk();

        $back->assertJsonPath('meta.prev_cursor', null);
        $this->assertSame($games->take(2)->pluck('id')->all(), array_column($back->json('data'), 'id'));
    }

    public function test_primary_image_uses_the_largest_area_and_keeps_variant_order(): void
    {
        $game = Game::factory()->create();
        $image = $game->images()->create(['is_primary' => true]);
        $image->variants()->createMany([
            ['width' => 320, 'height' => 90, 'url' => 'https://example.test/wide.webp'],
            ['width' => 200, 'height' => 200, 'url' => 'https://example.test/square.webp'],
        ]);

        $this->getJson('/api/public/games/'.$game->slug)->assertOk()
            ->assertJsonPath('data.image_url', 'https://example.test/square.webp')
            ->assertJsonPath('data.images.0.variants.0.width', 200)
            ->assertJsonPath('data.images.0.variants.1.width', 320);
    }
}
