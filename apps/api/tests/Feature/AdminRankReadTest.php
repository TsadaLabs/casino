<?php

namespace Tests\Feature;

use App\Models\CasinoRank;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class AdminRankReadTest extends CatalogTestCase
{
    public function test_admin_rank_pagination_uses_threshold_and_id_and_displays_configured_avatar(): void
    {
        config(['app.frontend_app_url' => 'https://app.example.test']);
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->withToken($admin->createToken('fixture')->plainTextToken);
        $extra = CasinoRank::create(['code' => 'inactive', 'name' => 'Inactive', 'is_active' => false,
            'threshold_xp' => 1000, 'benefits' => ['extra' => true], 'avatar_path' => '/ranks/demo.png']);
        $base = '/api/admin/ranks';
        $first = $this->getJson($base.'?per_page=2')->assertOk()->assertJsonPath('data.1.code', 'silver');
        $next = $this->getJson($base.'?per_page=2&cursor='.$first->json('meta.next_cursor'))
            ->assertOk()->assertJsonPath('data.0.id', $extra->id);
        $this->getJson($base.'?per_page=2&cursor='.$next->json('meta.prev_cursor'))
            ->assertOk()->assertJsonPath('data.0.code', 'bronze');
        $this->getJson($base.'?is_active=0')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($base.'?is_active=invalid')->assertUnprocessable();
        $this->getJson($base.'/'.$extra->id)->assertOk()
            ->assertJsonPath('data.avatar_url', 'https://app.example.test/ranks/demo.png');
        $this->getJson($base.'/999999')->assertNotFound();
    }
}
