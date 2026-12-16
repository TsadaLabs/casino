<?php

namespace Tests\Contracts;

use App\Models\Category;
use App\Models\Country;
use App\Models\Game;
use Tests\CatalogTestCase;

class RoutingTest extends CatalogTestCase
{
    public function test_prepare_committed_routing_fixtures(): void
    {
        Country::create(['code' => 'CY', 'name' => 'Cyprus', 'is_restricted' => true]);
        $category = Category::factory()->create(['name' => 'Synthetic catalog']);
        $game = Game::factory()->create(['name' => 'Catalog routing fixture', 'slug' => 'routing-fixture']);
        $category->games()->attach($game);

        $this->getJson('/api/public/home')->assertOk()->assertJsonPath('data.categories.0.games.0.name', $game->name);
        $this->getJson('/api/public/games?search=routing')->assertOk()->assertJsonPath('data.0.id', $game->id);
    }
}
