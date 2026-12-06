<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Currency;
use App\Models\Game;
use App\Models\Publisher;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class PublicGamesTest extends TestCase
{
    use RefreshAllDatabases;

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
}
