<?php

namespace Tests\Contracts;

use App\Models\Banner;
use App\Models\BannerPlacementItem;
use App\Models\User;

class AdminPlacementWriteTest extends AdminReferenceWriteCase
{
    protected const RESOURCE = 'banner-placements';

    protected function relatedState(): array
    {
        return [
            'items' => BannerPlacementItem::orderBy('id')->get()->makeHidden(['created_at', 'updated_at'])->toArray(),
            'banners' => Banner::orderBy('id')->pluck('id')->all(),
        ];
    }

    public function test_admin_placement_edits_preserve_links_on_invalid_reorder_and_cleanup_on_delete(): void
    {
        $one = Banner::create(['title' => ['en' => 'First'], 'image_url' => '/one.png']);
        $two = Banner::create(['title' => ['en' => 'Second'], 'image_url' => '/two.png']);
        $player = User::factory()->create(['role' => 'player'])->createToken('fixture')->plainTextToken;
        $token = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $input = ['key' => 'home_main', 'label' => 'Home', 'include_in_bootstrap' => true, 'max_items' => 4];
        $this->mutate($player, 'POST', null, $input, 403);
        $this->mutate($token, 'POST', null, ['key' => 'Bad Key'] + $input, 422);
        $id = $this->mutate($token, 'POST', null, $input, 201)['id'];
        $this->mutate($token, 'POST', null, $input, 422);
        $this->mutate($token, 'PUT', $id, ['max_items' => 101], 422);
        $this->mutate($token, 'PATCH', $id, ['max_items' => null, 'is_active' => false], 200);
        $this->mutate($player, 'POST', $id, ['banner_id' => $one->id], 403, '/banners');
        $this->mutate($token, 'POST', $id, ['banner_id' => 999999], 422, '/banners');
        $this->mutate($token, 'POST', $id, ['banner_id' => $one->id, 'sort_order' => 5], 201, '/banners');
        $this->mutate($token, 'POST', $id, ['banner_id' => $one->id], 422, '/banners');
        $item = $this->mutate($token, 'POST', $id, ['banner_id' => $two->id], 201, '/banners');
        $this->assertSame(6, $item['sort_order']);
        $this->mutate($token, 'PUT', $id, ['starts_at' => '2030-04-02', 'ends_at' => '2030-04-01'], 422, '/banners/'.$two->id);
        $this->mutate($token, 'PUT', $id, ['starts_at' => '2030-04-01', 'ends_at' => '2030-04-02', 'is_active' => false], 200, '/banners/'.$two->id);
        $this->mutate($token, 'POST', $id, ['banner_ids' => [$two->id]], 422, '/banners/reorder');
        $this->mutate($token, 'POST', $id, ['banner_ids' => [$one->id, $one->id]], 422, '/banners/reorder');
        $this->assertSame([5, 6], BannerPlacementItem::orderBy('id')->pluck('sort_order')->all());
        $this->mutate($token, 'POST', $id, ['banner_ids' => [$two->id, $one->id]], 200, '/banners/reorder');
        $this->assertSame([2, 1], BannerPlacementItem::orderBy('id')->pluck('sort_order')->all());
        $this->mutate($token, 'DELETE', $id, [], 204, '/banners/'.$one->id);
        $this->mutate($token, 'DELETE', $id, [], 404, '/banners/'.$one->id);
        $this->mutate($token, 'DELETE', $id, [], 204);
        $this->assertSame(0, BannerPlacementItem::count());
        $this->assertSame(2, Banner::count());
    }
}
