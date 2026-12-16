<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Game;
use App\Models\Publisher;
use App\Settings\GeneralSettings;
use App\Settings\LobbySettings;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class HomeTest extends CatalogTestCase
{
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

    public function test_lobby_limits_apply_to_each_category_after_filtering_inactive_games(): void
    {
        $settings = app(LobbySettings::class);
        $settings->category_rows_count = 2;
        $settings->category_row_games_limit = 1;
        $settings->publishers_menu_limit = 1;
        $settings->save();

        $publisher = Publisher::factory()->create(['name' => 'Amber']);
        Publisher::factory()->create(['name' => 'Blue']);
        foreach (['Third' => 3, 'First' => 1, 'Second' => 2] as $name => $position) {
            $category = Category::factory()->create(['sort_order' => $position, 'name' => $name]);
            foreach (['Z', 'A', 'B'] as $prefix) {
                $category->games()->attach(Game::factory()->create([
                    'publisher_id' => $publisher->id,
                    'name' => $prefix.' '.$name,
                    'is_active' => $prefix !== 'A',
                ]));
            }
        }

        $this->getJson('/api/public/home')->assertOk()
            ->assertJsonCount(2, 'data.categories')
            ->assertJsonCount(1, 'data.categories.0.games')
            ->assertJsonCount(1, 'data.categories.1.games')
            ->assertJsonPath('data.categories.0.games.0.name', 'B First')
            ->assertJsonPath('data.categories.1.games.0.name', 'B Second')
            ->assertJsonCount(1, 'data.publishers')
            ->assertJsonPath('data.publishers.0.name', 'Amber');
    }
}
