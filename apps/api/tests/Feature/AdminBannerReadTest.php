<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\BannerPlacement;
use App\Models\Bonus;
use App\Models\User;
use App\Support\Bonus\BonusStatus;
use App\Support\Bonus\BonusType;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class AdminBannerReadTest extends CatalogTestCase
{
    public function test_admin_banners_include_drafts_schedules_and_ordered_placement_items(): void
    {
        $base = '/api/admin/banners';
        $slots = '/api/admin/banner-placements';
        $this->getJson($base)->assertUnauthorized();
        $player = User::factory()->create(['role' => 'player']);
        $this->withToken($player->createToken('fixture')->plainTextToken);
        $this->getJson($slots)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->withToken($admin->createToken('fixture')->plainTextToken);

        $side = BannerPlacement::create(['key' => 'side', 'label' => 'Side', 'is_active' => false]);
        $home = BannerPlacement::create(['key' => 'home', 'label' => 'Home', 'max_items' => 1, 'include_in_bootstrap' => true]);
        $bonus = Bonus::create(['code' => 'EXTRA', 'name' => 'Extra', 'type' => BonusType::NO_DEPOSIT, 'status' => BonusStatus::ACTIVE]);
        $active = Banner::create(['title' => ['en' => 'First'], 'image_url' => '/one.png', 'status' => 'active']);
        $draft = Banner::create(['title' => ['en' => 'Offer', 'fr' => 'Offre'], 'image_url' => '/two.png',
            'link_type' => 'bonus', 'bonus_id' => $bonus->id, 'audience' => 'guests',
            'starts_at' => now()->addDay(), 'metadata' => ['theme' => 'light']]);
        $home->items()->create(['banner_id' => $draft->id, 'sort_order' => 4, 'is_active' => false]);
        $home->items()->create(['banner_id' => $active->id, 'sort_order' => 1, 'ends_at' => now()->addWeek()]);
        $side->items()->create(['banner_id' => $draft->id, 'sort_order' => 2]);

        $first = $this->getJson($base.'?per_page=1')->assertOk()->assertJsonPath('data.0.id', $draft->id)
            ->assertJsonPath('data.0.placements.0.placement_key', 'side')->assertJsonPath('data.0.bonus.code', 'EXTRA')
            ->assertJsonPath('meta.filters.status_options', ['draft', 'active', 'inactive']);
        $second = $this->getJson($base.'?per_page=1&cursor='.$first->json('meta.next_cursor'))->assertOk()
            ->assertJsonPath('data.0.id', $active->id);
        $this->getJson($base.'?per_page=1&cursor='.$second->json('meta.prev_cursor'))->assertOk();
        $this->getJson($base.'?status=draft&audience=guests&link_type=bonus&search=OFFRE')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($base.'?search='.$active->id)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($base.'?link_type=invalid')->assertUnprocessable();
        $this->getJson($base.'/'.$draft->id)->assertOk()->assertJsonCount(2, 'data.placements');
        $page = $this->getJson($slots.'?per_page=1')->assertOk()->assertJsonPath('data.0.key', 'home');
        $next = $this->getJson($slots.'?per_page=1&cursor='.$page->json('meta.next_cursor'))->assertOk()->assertJsonPath('data.0.key', 'side');
        $this->getJson($slots.'?per_page=1&cursor='.$next->json('meta.prev_cursor'))->assertOk();
        $this->getJson($slots.'/'.$home->id)->assertOk()->assertJsonPath('data.max_items', 1);
        $items = $slots.'/'.$home->id.'/banners';
        $this->getJson($items)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.banner.id', $active->id);
        $bonus->delete();
        $this->getJson($base.'/'.$draft->id)->assertOk()->assertJsonPath('data.bonus', null);
        $draft->delete();
        $this->getJson($base.'/'.$draft->id)->assertNotFound();
        $this->getJson($base)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($items)->assertOk()->assertJsonPath('data.1.banner', null);
        $this->getJson($slots.'/999999/banners')->assertNotFound();
    }
}
