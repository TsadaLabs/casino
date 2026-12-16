<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\BannerPlacement;
use App\Support\Banners\BannerAudience;
use App\Support\Banners\BannerLinkType;
use App\Support\Banners\BannerStatus;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class PublicBannerTest extends CatalogTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_bootstrap_returns_active_included_placement_banners_in_order(): void
    {
        $placement = BannerPlacement::query()->create([
            'key' => 'home_carousel',
            'label' => 'Home carousel',
            'is_active' => true,
            'include_in_bootstrap' => true,
            'max_items' => 2,
        ]);

        $hiddenPlacement = BannerPlacement::query()->create([
            'key' => 'promotions_top',
            'label' => 'Promotions top',
            'is_active' => true,
            'include_in_bootstrap' => false,
        ]);

        $second = $this->createBanner([
            'title' => ['en' => 'Second', 'fr' => 'Deuxieme'],
            'image_url' => '/banners/banner-2.png',
        ]);
        $first = $this->createBanner([
            'title' => ['en' => 'First', 'fr' => 'Premier'],
            'image_url' => '/banners/banner-1.png',
            'mobile_image_url' => '/banners/banner-1-mobile.png',
        ]);
        $inactive = $this->createBanner([
            'title' => ['en' => 'Inactive'],
            'status' => BannerStatus::INACTIVE,
        ]);

        $placement->items()->create(['banner_id' => $second->id, 'sort_order' => 2, 'is_active' => true]);
        $placement->items()->create(['banner_id' => $first->id, 'sort_order' => 1, 'is_active' => true]);
        $placement->items()->create(['banner_id' => $inactive->id, 'sort_order' => 3, 'is_active' => true]);
        $hiddenPlacement->items()->create(['banner_id' => $first->id, 'sort_order' => 1, 'is_active' => true]);

        $response = $this->getJson('/api/public/bootstrap?locale=fr');

        $response->assertOk();
        $response->assertJsonPath('data.banners.placements.home_carousel.0.title', 'Premier');
        $response->assertJsonPath('data.banners.placements.home_carousel.0.mobile_image_url', '/banners/banner-1-mobile.png');
        $response->assertJsonPath('data.banners.placements.home_carousel.1.title', 'Deuxieme');
        $response->assertJsonMissingPath('data.banners.placements.promotions_top');
        $response->assertJsonCount(2, 'data.banners.placements.home_carousel');
    }

    public function test_public_banners_filter_by_audience_schedule_and_placement_item_state(): void
    {
        $placement = BannerPlacement::query()->create([
            'key' => 'home_carousel',
            'label' => 'Home carousel',
            'is_active' => true,
        ]);

        $guest = $this->createBanner([
            'title' => ['en' => 'Guest'],
            'audience' => BannerAudience::GUESTS,
        ]);
        $authenticated = $this->createBanner([
            'title' => ['en' => 'Authenticated'],
            'audience' => BannerAudience::AUTHENTICATED,
        ]);
        $future = $this->createBanner([
            'title' => ['en' => 'Future'],
            'starts_at' => now()->addDay(),
        ]);

        $placement->items()->create(['banner_id' => $guest->id, 'sort_order' => 1, 'is_active' => true]);
        $placement->items()->create(['banner_id' => $authenticated->id, 'sort_order' => 2, 'is_active' => true]);
        $placement->items()->create(['banner_id' => $future->id, 'sort_order' => 3, 'is_active' => true]);

        $this->getJson('/api/public/banners?placement=home_carousel&audience=guests')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Guest');

        $this->getJson('/api/public/banners?placement=home_carousel&audience=authenticated')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Authenticated');
    }

    public function test_content_validation_missing_placement_and_inactive_placement(): void
    {
        $this->getJson('/api/public/banners')->assertUnprocessable();
        $this->getJson('/api/public/banners?placement=missing')->assertNotFound();
        $this->getJson('/api/public/bootstrap?audience=unknown')->assertUnprocessable();
        $this->getJson('/api/public/banners?placement=hero&audience=unknown&locale=12345678901')->assertUnprocessable();
        BannerPlacement::create(['key' => 'archived', 'label' => 'Archived', 'is_active' => false]);
        $this->getJson('/api/public/banners?placement=archived')->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_bootstrap_cache_separates_audiences_and_locales_and_respects_the_item_limit(): void
    {
        $placement = BannerPlacement::create([
            'key' => 'hero', 'label' => 'Hero', 'is_active' => true, 'include_in_bootstrap' => true, 'max_items' => 1,
        ]);
        foreach (['guests', 'authenticated', 'all'] as $index => $audience) {
            $banner = $this->createBanner([
                'audience' => $audience, 'title' => ['de' => 'DE '.$audience, 'en' => 'EN '.$audience],
                'subtitle' => ['it' => ' Prima ', 'fr' => 'Autre'],
            ]);
            $placement->items()->create(['banner_id' => $banner->id, 'sort_order' => $index, 'is_active' => true]);
        }

        foreach (['guests', 'authenticated'] as $audience) {
            foreach (['de', 'en'] as $locale) {
                $this->getJson("/api/public/bootstrap?locale={$locale}&audience={$audience}")->assertOk()
                    ->assertJsonCount(1, 'data.banners.placements.hero')
                    ->assertJsonPath('data.banners.placements.hero.0.title', strtoupper($locale).' '.$audience)
                    ->assertJsonPath('data.banners.placements.hero.0.subtitle', 'Prima');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createBanner(array $overrides = []): Banner
    {
        return Banner::query()->create(array_merge([
            'title' => ['en' => 'Banner'],
            'subtitle' => null,
            'cta_label' => null,
            'image_url' => '/banners/banner-1.png',
            'link_type' => BannerLinkType::INTERNAL,
            'link_target' => '/register',
            'status' => BannerStatus::ACTIVE,
            'audience' => BannerAudience::ALL,
            'starts_at' => null,
            'ends_at' => null,
        ], $overrides));
    }
}
