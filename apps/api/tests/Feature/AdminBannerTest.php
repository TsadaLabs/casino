<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\BannerPlacement;
use App\Models\User;
use App\Support\Banners\BannerAudience;
use App\Support\Banners\BannerLinkType;
use App\Support\Banners\BannerStatus;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class AdminBannerTest extends TestCase
{
    use RefreshAllDatabases;

    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        Sanctum::actingAs($admin);

        return $admin;
    }

    /**
     * @return array<string, mixed>
     */
    private function validBannerPayload(): array
    {
        return [
            'title' => [
                'en' => 'Welcome Banner',
                'fr' => 'Banniere de bienvenue',
            ],
            'subtitle' => [
                'en' => 'Start playing today',
            ],
            'cta_label' => [
                'en' => 'Register',
            ],
            'image_url' => '/banners/banner-1.png',
            'mobile_image_url' => '/banners/banner-1-mobile.png',
            'link_type' => BannerLinkType::INTERNAL,
            'link_target' => '/register',
            'status' => BannerStatus::ACTIVE,
            'audience' => BannerAudience::GUESTS,
            'metadata' => [
                'tracking_label' => 'welcome',
            ],
        ];
    }

    public function test_guest_and_player_cannot_access_admin_banner_endpoints(): void
    {
        $this->getJson('/api/admin/banners')->assertUnauthorized();
        $this->postJson('/api/admin/banner-placements', [])->assertUnauthorized();

        $player = User::factory()->create(['role' => 'player']);
        Sanctum::actingAs($player);

        $this->getJson('/api/admin/banners')->assertForbidden();
        $this->postJson('/api/admin/banner-placements', [])->assertForbidden();
    }

    public function test_admin_can_create_banner_placement_and_attach_banner(): void
    {
        $this->actingAsAdmin();

        $placementResponse = $this->postJson('/api/admin/banner-placements', [
            'key' => 'home_carousel',
            'label' => 'Home carousel',
            'is_active' => true,
            'include_in_bootstrap' => true,
            'max_items' => 6,
        ]);

        $placementResponse->assertCreated();
        $placementResponse->assertJsonPath('data.key', 'home_carousel');
        $placementId = (int) $placementResponse->json('data.id');

        $bannerResponse = $this->postJson('/api/admin/banners', $this->validBannerPayload());
        $bannerResponse->assertCreated();
        $bannerResponse->assertJsonPath('data.title.en', 'Welcome Banner');
        $bannerResponse->assertJsonPath('data.link_type', BannerLinkType::INTERNAL);
        $bannerResponse->assertJsonPath('data.mobile_image_url', '/banners/banner-1-mobile.png');

        $bannerId = (int) $bannerResponse->json('data.id');

        $attachResponse = $this->postJson('/api/admin/banner-placements/'.$placementId.'/banners', [
            'banner_id' => $bannerId,
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $attachResponse->assertCreated();
        $attachResponse->assertJsonPath('data.banner_id', $bannerId);
        $attachResponse->assertJsonPath('data.placement_id', $placementId);
        $attachResponse->assertJsonPath('data.sort_order', 2);

        $this->getJson('/api/admin/banner-placements/'.$placementId.'/banners')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.banner.id', $bannerId);
    }

    public function test_admin_can_update_reorder_deactivate_and_delete_banner(): void
    {
        $this->actingAsAdmin();

        $placement = BannerPlacement::query()->create([
            'key' => 'home_carousel',
            'label' => 'Home carousel',
            'is_active' => true,
        ]);

        $first = Banner::query()->create($this->validBannerPayload());
        $second = Banner::query()->create(array_merge($this->validBannerPayload(), [
            'title' => ['en' => 'Second'],
            'image_url' => '/banners/banner-2.png',
        ]));

        $placement->items()->create(['banner_id' => $first->id, 'sort_order' => 1, 'is_active' => true]);
        $placement->items()->create(['banner_id' => $second->id, 'sort_order' => 2, 'is_active' => true]);

        $this->putJson('/api/admin/banner-placements/'.$placement->id.'/banners/'.$first->id, [
            'sort_order' => 5,
            'is_active' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.sort_order', 5)
            ->assertJsonPath('data.is_active', false);

        $this->postJson('/api/admin/banner-placements/'.$placement->id.'/banners/reorder', [
            'banner_ids' => [$second->id, $first->id],
        ])->assertOk();

        $this->assertDatabaseHas('banner_placement_items', [
            'placement_id' => $placement->id,
            'banner_id' => $second->id,
            'sort_order' => 1,
        ]);

        $this->postJson('/api/admin/banners/'.$first->id.'/deactivate')
            ->assertOk()
            ->assertJsonPath('data.status', BannerStatus::INACTIVE);

        $this->deleteJson('/api/admin/banners/'.$first->id)
            ->assertOk()
            ->assertJsonPath('meta.deleted', true);

        $this->assertSoftDeleted('banners', ['id' => $first->id]);
    }

    public function test_banner_link_validation_depends_on_link_type(): void
    {
        $this->actingAsAdmin();

        $payload = $this->validBannerPayload();
        $payload['link_type'] = BannerLinkType::EXTERNAL;
        $payload['link_target'] = '/not-absolute';

        $this->postJson('/api/admin/banners', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['link_target']);

        $payload = $this->validBannerPayload();
        $payload['link_type'] = BannerLinkType::BONUS;
        $payload['link_target'] = null;

        $this->postJson('/api/admin/banners', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['bonus_id']);
    }
}
