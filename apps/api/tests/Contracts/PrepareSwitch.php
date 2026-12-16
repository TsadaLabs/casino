<?php

namespace Tests\Contracts;

use App\Models\Category;
use App\Models\Country;
use App\Models\Game;
use App\Models\User;
use Tests\CatalogTestCase;

// Only the guarded switch target runs this committed, synthetic fixture.
class PrepareSwitch extends CatalogTestCase
{
    public function test_prepare_reference(): void
    {
        $password = getenv('TEST_ADMIN_PASSWORD');
        $this->assertSame('both', getenv('CATALOG_TEST_TARGET'));
        $this->assertIsString($password);
        $this->assertTrue(strlen($password) >= 24);
        User::factory()->create(['email' => 'admin@example.test', 'role' => 'admin', 'password' => bcrypt($password), 'email_verified_at' => now()]);
        Country::create(['code' => 'CY', 'name' => 'Cyprus', 'is_restricted' => true]);
        $category = Category::factory()->create(['name' => 'Synthetic catalog']);
        $game = Game::factory()->create(['name' => 'Catalog routing fixture', 'slug' => 'routing-fixture']);
        $category->games()->attach($game);
        $this->assertDatabaseCount('games', 1);
    }
}
