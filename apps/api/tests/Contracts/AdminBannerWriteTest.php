<?php

namespace Tests\Contracts;

use App\Models\Banner;
use App\Models\BannerPlacement;
use App\Models\Bonus;
use App\Models\User;
use App\Support\Bonus\BonusStatus;
use App\Support\Bonus\BonusType;

class AdminBannerWriteTest extends AdminReferenceWriteCase
{
    protected const RESOURCE = 'banners';

    protected function relatedState(): array
    {
        return ['deleted' => Banner::onlyTrashed()->orderBy('id')->pluck('id')->all()];
    }

    public function test_admin_banners_validate_transitions_localize_and_soft_delete(): void
    {
        $bonus = Bonus::create(['code' => 'EXTRA', 'name' => 'Extra', 'type' => BonusType::NO_DEPOSIT, 'status' => BonusStatus::ACTIVE]);
        $token = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $input = ['title' => ['EN' => ' First ', 'fr' => 'Offre'], 'subtitle' => ['en' => null], 'image_url' => '/one.png',
            'link_type' => 'none', 'status' => 'draft', 'audience' => 'all', 'metadata' => ['theme' => 'light']];
        $this->mutate(null, 'POST', null, $input, 401);
        $this->mutate($token, 'POST', null, ['title' => []] + $input, 422);
        $this->mutate($token, 'POST', null, ['link_type' => 'game'] + $input, 422);
        $this->mutate($token, 'POST', null, ['link_type' => 'external', 'link_target' => '/relative'] + $input, 422);
        $banner = $this->mutate($token, 'POST', null, $input, 201);
        $id = $banner['id'];
        $this->assertSame('First', $banner['title']['en']);
        $this->assertSame([], $banner['subtitle']);
        $placement = BannerPlacement::create(['key' => 'home', 'label' => 'Home']);
        $placement->items()->create(['banner_id' => $id]);
        $this->mutate($token, 'PUT', $id, ['link_type' => 'bonus'], 422);
        $this->mutate($token, 'PUT', $id, ['link_type' => 'bonus', 'bonus_id' => 99999], 422);
        $linked = $this->mutate($token, 'PUT', $id, ['link_type' => 'bonus', 'bonus_id' => $bonus->id], 200);
        $this->assertSame('EXTRA', $linked['bonus']['code']);
        $this->assertSame('home', $linked['placements'][0]['placement_key']);
        $this->mutate($token, 'PUT', $id, ['link_type' => 'none'], 422);
        $this->mutate($token, 'PUT', $id, ['link_type' => 'external', 'bonus_id' => null,
            'link_target' => 'https://example.test/news', 'starts_at' => '2030-01-01', 'ends_at' => '2030-01-02'], 200);
        $this->mutate($token, 'PUT', $id, ['link_type' => 'none'], 422);
        $this->mutate($token, 'PUT', $id, ['link_type' => 'none', 'link_target' => null, 'metadata' => null], 200);
        $this->mutate($token, 'POST', $id, [], 200, '/activate');
        $this->mutate($token, 'POST', $id, [], 200, '/deactivate');
        $this->mutate($token, 'DELETE', $id, [], 200);
        $this->assertTrue(Banner::onlyTrashed()->whereKey($id)->exists());
        $this->assertSame(1, $placement->items()->count());
        $this->mutate($token, 'POST', $id, [], 404, '/activate');
    }
}
