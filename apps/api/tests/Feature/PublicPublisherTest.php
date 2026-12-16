<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\Publisher;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class PublicPublisherTest extends CatalogTestCase
{
    public function test_index_returns_cursor_paginated_publishers(): void
    {
        Publisher::factory()->count(5)->create();

        $firstPageResponse = $this->getJson('/api/public/publishers?per_page=2');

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

        $secondPageResponse = $this->getJson('/api/public/publishers?per_page=2&cursor='.urlencode((string) $nextCursor));

        $secondPageResponse->assertOk();
        $secondPageResponse->assertJsonCount(2, 'data');

        $secondPageIds = collect($secondPageResponse->json('data'))->pluck('id')->all();

        $this->assertEmpty(array_intersect($firstPageIds, $secondPageIds));
    }

    public function test_games_returns_cursor_paginated_games_for_publisher_slug(): void
    {
        $publisher = Publisher::factory()->create([
            'slug' => 'main-publisher',
        ]);

        $otherPublisher = Publisher::factory()->create();

        Game::factory()->count(5)->create([
            'publisher_id' => $publisher->id,
        ]);

        Game::factory()->count(3)->create([
            'publisher_id' => $otherPublisher->id,
        ]);

        $firstPageResponse = $this->getJson('/api/public/publishers/main-publisher/games?per_page=2');

        $firstPageResponse->assertOk();
        $firstPageResponse->assertJsonCount(2, 'data');
        $firstPageResponse->assertJsonStructure([
            'data' => [
                '*' => ['id', 'publisher_id', 'name', 'slug', 'image_url'],
            ],
            'links' => ['first', 'last', 'prev', 'next'],
            'meta' => ['path', 'per_page', 'next_cursor', 'prev_cursor'],
        ]);

        $this->assertTrue(
            collect($firstPageResponse->json('data'))
                ->pluck('publisher_id')
                ->every(fn ($publisherId) => $publisherId === $publisher->id)
        );

        $nextCursor = $firstPageResponse->json('meta.next_cursor');

        $this->assertNotNull($nextCursor);

        $secondPageResponse = $this->getJson('/api/public/publishers/main-publisher/games?per_page=2&cursor='.urlencode((string) $nextCursor));

        $secondPageResponse->assertOk();
        $secondPageResponse->assertJsonCount(2, 'data');

        $this->assertTrue(
            collect($secondPageResponse->json('data'))
                ->pluck('publisher_id')
                ->every(fn ($publisherId) => $publisherId === $publisher->id)
        );
    }

    public function test_games_returns_not_found_for_unknown_publisher_slug(): void
    {
        $response = $this->getJson('/api/public/publishers/unknown-slug/games');

        $response->assertNotFound();
    }

    public function test_show_returns_metadata_and_rejects_an_unknown_slug(): void
    {
        $publisher = Publisher::factory()->create(['social_links' => ['site' => 'https://example.test']]);

        $this->getJson('/api/public/publishers/'.$publisher->slug)->assertOk()
            ->assertJsonPath('data.social_links.site', 'https://example.test');
        $this->getJson('/api/public/publishers/unknown-slug')->assertNotFound();
    }
}
