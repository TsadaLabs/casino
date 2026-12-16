<?php

namespace Tests\Contracts;

use App\Models\Category;
use App\Models\Currency;
use App\Models\Publisher;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AdminGameWriteTest extends AdminReferenceWriteCase
{
    protected const RESOURCE = 'games';

    protected function relatedState(): array
    {
        return [
            'categories' => DB::table('category_game')->orderBy('game_id')->orderBy('category_id')->get()->all(),
            'currencies' => DB::table('game_currency')->orderBy('game_id')->orderBy('currency_id')->get()->all(),
            'images' => DB::table('images')->orderBy('id')->get(['id', 'imageable_type', 'imageable_id', 'is_primary'])->all(),
            'variants' => DB::table('image_variants')->orderBy('id')->get(['id', 'image_id', 'width', 'height', 'url'])->all(),
        ];
    }

    public function test_games_sync_relations_and_enforce_image_ownership(): void
    {
        $token = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $publisher = Publisher::factory()->create(['name' => 'One', 'slug' => 'one', 'image_url' => null]);
        $category = Category::factory()->create(['name' => 'Two', 'slug' => 'two', 'image_url' => null]);
        $currency = Currency::factory()->create(['name' => 'Dollar', 'code' => 'USD', 'sort_order' => 2]);
        $url = 'https://cdn.example.test/game.webp';
        $input = ['publisher_id' => $publisher->id, 'name' => 'Game', 'slug' => 'demo', 'image_url' => $url,
            'category_ids' => [$category->id], 'currency_ids' => [$currency->id]];
        $this->mutate($token, 'POST', null, ['publisher_id' => 999999] + $input, 422);
        $game = $this->mutate($token, 'POST', null, $input, 201);
        $id = $game['id'];
        $this->assertSame($url, $game['image_url']);
        $image = $game['images'][0]['id'];
        $this->mutate($token, 'PATCH', $id, ['name' => 'Unexpected', 'currency_ids' => [999999]], 422);
        $this->assertDatabaseHas('games', ['id' => $id, 'name' => 'Game']);
        $this->mutate($token, 'PUT', $id, ['category_ids' => [], 'currency_ids' => null, 'image_url' => 'https://cdn.example.test/new.webp'], 200);
        $this->assertDatabaseCount('category_game', 0);
        $this->assertDatabaseCount('game_currency', 0);
        $this->assertDatabaseCount('images', 2);
        $this->mutate($token, 'PATCH', $id, ['image_url' => null], 200);
        $updated = $this->mutate($token, 'PUT', $id, [], 200, "/images/{$image}/primary");
        $this->assertSame($url, $updated['image_url']);
        $other = $this->mutate($token, 'POST', null, ['publisher_id' => $publisher->id, 'name' => 'Other', 'slug' => 'other'], 201);
        $this->mutate($token, 'PUT', $other['id'], [], 404, "/images/{$image}/primary");
        $this->mutate($token, 'POST', null, ['confirm' => false], 422, '/disable-without-images');
        $result = $this->mutate($token, 'POST', null, ['confirm' => true], 200, '/disable-without-images');
        $this->assertSame(1, $result['disabled_games']);
        $this->mutate($token, 'DELETE', $id, [], 204);
        $this->assertDatabaseCount('image_variants', 0);
        $this->assertDatabaseCount('images', 0);
    }
}
