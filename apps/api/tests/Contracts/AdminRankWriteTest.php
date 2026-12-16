<?php

namespace Tests\Contracts;

use App\Models\User;
use App\Models\UserRankProgress;

class AdminRankWriteTest extends AdminReferenceWriteCase
{
    protected const RESOURCE = 'ranks';

    protected function relatedState(): array
    {
        return ['progress' => UserRankProgress::orderBy('id')->get(['user_id', 'lifetime_xp', 'rank_id'])->toArray()];
    }

    public function test_rank_edits_keep_player_xp_and_clear_removed_rank_reference(): void
    {
        config(['app.frontend_app_url' => 'https://app.example.test']);
        $player = User::factory()->create(['role' => 'player']);
        $token = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $input = ['code' => 'DIAMOND', 'name' => 'Diamond', 'threshold_xp' => 50000,
            'benefits' => ['cashback_percent' => 5], 'avatar_path' => '/ranks/diamond.png'];
        $this->mutate($player->createToken('fixture')->plainTextToken, 'POST', null, $input, 403);
        $this->mutate($token, 'POST', null, ['threshold_xp' => -1] + $input, 422);
        $this->mutate($token, 'POST', null, ['avatar_path' => 'https://example.test/x'] + $input, 422);
        $rank = $this->mutate($token, 'POST', null, $input, 201);
        $this->assertSame('diamond', $rank['code']);
        $this->assertSame('https://app.example.test/ranks/diamond.png', $rank['avatar_url']);
        $this->mutate($token, 'POST', null, ['code' => 'diamond'] + $input, 422);
        $progress = UserRankProgress::create(['user_id' => $player->id, 'rank_id' => $rank['id'], 'lifetime_xp' => 65000]);
        $this->mutate($token, 'PATCH', $rank['id'], ['code' => 'bronze'], 422);
        $this->mutate($token, 'PUT', $rank['id'], ['threshold_xp' => 55000, 'is_active' => false, 'avatar_path' => null], 200);
        $this->assertSame($rank['id'], $progress->fresh()->rank_id);
        $this->mutate($token, 'DELETE', $rank['id'], [], 204);
        $this->assertNull($progress->fresh()->rank_id);
        $this->assertSame(65000, $progress->fresh()->lifetime_xp);
    }
}
