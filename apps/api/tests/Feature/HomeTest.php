<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Game;
use App\Models\Publisher;
use App\Settings\GeneralSettings;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class HomeTest extends TestCase
{
    use RefreshAllDatabases;

    public function test_home_returns_categories_and_publishers_created_by_factories(): void
    {
        $categories = Category::factory()->count(12)->create();
        $publishers = Publisher::factory()->count(15)->create();

        $games = Game::factory()->count(25)->create([
            'publisher_id' => $publishers->first()->id,
        ]);

        $firstCategory = $categories->sortBy('name')->first();
        $firstCategory->games()->attach($games->pluck('id'));

        $generalSettings = app(GeneralSettings::class);
        $generalSettings->horizontal_logo_url = 'https://files.example.com/brand/logo-horizontal.webp';
        $generalSettings->square_logo_url = 'https://files.example.com/brand/logo-square.webp';
        $generalSettings->save();

        $response = $this->getJson('/api/public/home');

        $response->assertOk();
        $response->assertJsonCount(10, 'data.categories');
        $response->assertJsonCount(10, 'data.publishers');
        $response->assertJsonPath('data.settings.general.name', 'Tsada Casino');
        $response->assertJsonPath('data.settings.general.horizontal_logo_url', 'https://files.example.com/brand/logo-horizontal.webp');
        $response->assertJsonPath('data.settings.general.square_logo_url', 'https://files.example.com/brand/logo-square.webp');
        $response->assertJsonPath('data.settings.lobby.category_rows_count', 10);
        $response->assertJsonPath('data.settings.lobby.categories_menu_limit', 10);
        $response->assertJsonPath('data.settings.lobby.category_row_games_limit', 20);
        $response->assertJsonPath('data.settings.lobby.categories_menu_order', 1);
        $response->assertJsonPath('data.settings.lobby.publishers_menu_limit', 10);
        $response->assertJsonPath('data.settings.lobby.publishers_menu_order', 3);
        $response->assertJsonCount(20, 'data.categories.0.games');
        $response->assertJsonPath('data.categories.0.id', $firstCategory->id);

        $response->assertJsonStructure([
            'data' => [
                'categories' => [
                    '*' => [
                        'id',
                        'name',
                        'slug',
                        'image_url',
                        'games' => [
                            '*' => [
                                'id',
                                'publisher_id',
                                'name',
                                'slug',
                                'image_url',
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        foreach ($categories->sortBy('name')->take(10) as $category) {
            $response->assertJsonFragment([
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'image_url' => $category->image_url,
            ]);
        }

        foreach ($publishers->sortBy('name')->take(10) as $publisher) {
            $response->assertJsonFragment([
                'id' => $publisher->id,
                'name' => $publisher->name,
                'slug' => $publisher->slug,
                'image_url' => $publisher->image_url,
            ]);
        }
    }
}
