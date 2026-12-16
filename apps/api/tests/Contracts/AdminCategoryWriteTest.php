<?php

namespace Tests\Contracts;

use App\Models\Game;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AdminCategoryWriteTest extends AdminReferenceWriteCase
{
    protected const RESOURCE = 'categories';

    protected function relatedState(): array
    {
        return ['links' => DB::table('category_game')->orderBy('category_id')->orderBy('game_id')->get()->all()];
    }

    public function test_categories_validate_and_replace_links_without_deleting_games(): void
    {
        $token = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $first = Game::factory()->withImage('https://cdn.example.test/f.webp')->create(['name' => 'First', 'slug' => 'first']);
        $second = Game::factory()->create(['name' => 'Second', 'slug' => 'second', 'is_active' => false]);
        $input = ['name' => 'Lobby', 'slug' => 'lobby'];
        $this->mutate(null, 'POST', null, $input, 401);
        $category = $this->mutate($token, 'POST', null, $input, 201);
        $id = $category['id'];
        $this->assertSame(100, $category['sort_order']);
        $this->mutate($token, 'POST', null, $input, 422);
        $this->mutate($token, 'PATCH', $id, ['sort_order' => 3, 'image_url' => 'https://cdn.example.test/l.webp'], 200);
        $linked = $this->mutate($token, 'PUT', $id, ['game_ids' => [$first->id, $second->id]], 200, '/games');
        $this->assertSame(2, $linked['games_count']);
        $this->assertSame('https://cdn.example.test/f.webp', $linked['games'][0]['image_url']);
        foreach ([[], [999999], [$first->id, $first->id]] as $ids) {
            $this->mutate($token, 'PUT', $id, ['game_ids' => $ids], 422, '/games');
            $this->assertDatabaseCount('category_game', 2);
        }
        $linked = $this->mutate($token, 'PUT', $id, ['game_ids' => [$second->id]], 200, '/games');
        $this->assertFalse($linked['games'][0]['is_active']);
        $this->mutate($token, 'DELETE', $id, [], 204);
        $this->assertDatabaseCount('category_game', 0);
        $this->assertDatabaseCount('games', 2);
    }
}
