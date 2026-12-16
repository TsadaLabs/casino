<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Currency;
use App\Models\Game;
use App\Models\Publisher;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class AdminCatalogReadTest extends CatalogTestCase
{
    public function test_admin_catalog_keeps_inactive_games_counts_and_nested_image_variants(): void
    {
        $base = '/api/admin/';
        $this->getJson($base.'games')->assertUnauthorized();
        $player = User::factory()->create(['role' => 'player']);
        $this->withToken($player->createToken('fixture')->plainTextToken)->getJson($base.'publishers')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->withToken($admin->createToken('fixture')->plainTextToken);

        $publisher = Publisher::factory()->create(['name' => 'North Studio', 'social_links' => ['site' => 'https://example.test']]);
        $category = Category::factory()->create(['name' => 'Lobby Picks']);
        $active = Game::factory()->withImage('https://cdn.example.test/lobby.webp')->create([
            'publisher_id' => $publisher->id, 'name' => 'First', 'is_active' => true,
        ]);
        $hidden = Game::factory()->create(['publisher_id' => $publisher->id, 'name' => 'Second', 'is_active' => false]);
        $active->currencies()->attach(Currency::factory()->create(['is_enabled' => false]));
        $category->games()->attach([$active->id, $hidden->id]);
        Category::factory()->create();
        Publisher::factory()->create(['name' => 'Outside']);

        foreach (['categories', 'publishers', 'games'] as $name) {
            $url = $base.$name;
            $first = $this->getJson($url.'?per_page=1')->assertOk()->assertJsonCount(1, 'data');
            if ($name !== 'games') {
                $first->assertJsonPath('data.0.games_count', 2)->assertJsonMissingPath('data.0.games');
            }
            $second = $this->getJson($url.'?per_page=1&cursor='.$first->json('meta.next_cursor'))->assertOk();
            $this->getJson($url.'?per_page=1&cursor='.$second->json('meta.prev_cursor'))
                ->assertOk()->assertJsonPath('data.0.id', $first->json('data.0.id'));
            $this->getJson($url.'/999999')->assertNotFound();
            $this->getJson($url.'?per_page=101')->assertUnprocessable();
        }
        $this->getJson($base.'categories/'.$category->id)->assertOk()->assertJsonCount(2, 'data.games')
            ->assertJsonPath('data.games.0.images.0.variants.0.url', 'https://cdn.example.test/lobby.webp')
            ->assertJsonMissingPath('data.games.0.publisher')->assertJsonMissingPath('data.games_count');
        $this->getJson($base.'publishers/'.$publisher->id)->assertOk()->assertJsonPath('data.games_count', 2);
        $this->getJson($base.'games/'.$active->id)->assertOk()->assertJsonPath('data.currencies.0.is_enabled', false);
        $this->getJson($base.'games/'.$hidden->id)->assertOk()->assertJsonPath('data.is_active', false);
        foreach (['north', 'picks'] as $term) {
            $this->getJson($base.'games?search='.$term.'&is_active=0')->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $hidden->id);
        }
        $this->getJson($base.'games?search='.$active->id)->assertOk()->assertJsonPath('data.0.id', $active->id);
        $this->getJson($base.'games?is_active=true')->assertUnprocessable();
        $this->getJson($base.'games?search='.str_repeat('q', 256))->assertUnprocessable();
    }
}
