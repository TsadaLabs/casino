<?php

namespace Tests\Contracts;

use App\Models\Category;
use App\Models\Game;
use App\Models\Image;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AdminCatalogClearWriteTest extends AdminStorageCase
{
    private function clear(?string $token, array $input, int $status, string $step): void
    {
        $body = $this->adminRequest($token, 'POST', 'catalog/clear', $input, $status);
        $counts = [];
        foreach (['games', 'categories', 'publishers', 'category_game', 'images', 'image_variants'] as $table) {
            $counts[$table] = DB::table($table)->count();
        }
        $this->recordResults('clear-'.$step, ['response' => $body, 'counts' => $counts, 'storage' => $this->storedPaths()]);
    }

    public function test_clear_only_removes_catalog_and_game_objects_after_confirmation(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $token = $admin->createToken('fixture')->plainTextToken;
        $player = User::factory()->create(['role' => 'player'])->createToken('fixture')->plainTextToken;
        $category = Category::factory()->create();
        foreach (Game::factory()->count(2)->create() as $game) {
            $game->categories()->attach($category->id);
            $image = $game->images()->create(['is_primary' => true]);
            $path = 'games/'.$game->id.'/image.jpg';
            $image->variants()->create(['url' => 'https://assets.example.test/'.$path]);
            $this->storeObject($path, 'fixture');
        }
        Image::create(['imageable_type' => User::class, 'imageable_id' => $admin->id, 'is_primary' => true]);
        $this->storeObject('games/orphan.jpg', 'fixture');
        $this->storeObject('games-archive/keep.jpg', 'fixture');
        $this->storeObject('media/games/keep.jpg', 'fixture');
        $this->clear(null, ['confirm' => true], 401, 'guest');
        $this->clear($player, ['confirm' => true], 403, 'player');
        $this->clear($token, [], 422, 'missing');
        $this->clear($token, ['confirm' => false], 422, 'false');
        $this->clear($token, ['confirm' => 'no'], 422, 'no');
        if (getenv('WRITE_TEST_TARGET') === 'go') {
            DB::statement('CREATE TABLE contract_protected_category (id bigint PRIMARY KEY REFERENCES categories(id))');
            DB::table('contract_protected_category')->insert(['id' => $category->id]);
            $this->adminRequest($token, 'POST', 'catalog/clear', ['confirm' => true], 500);
            $this->assertDatabaseCount('games', 2);
            $this->assertDatabaseCount('image_variants', 2);
            $this->assertCount(5, $this->storedPaths());
            DB::table('contract_protected_category')->where('id', $category->id)->delete();
        }
        $this->clear($token, ['confirm' => 'yes'], 200, 'confirmed');
        $this->assertSame(['games-archive/keep.jpg', 'media/games/keep.jpg'], $this->storedPaths());
        $this->assertSame(User::class, Image::sole()->imageable_type);
        $this->assertDatabaseCount('games', 0);
        $this->assertDatabaseCount('category_game', 0);
        $this->assertDatabaseCount('image_variants', 0);
        $this->clear($token, ['confirm' => true], 200, 'empty');
    }
}
