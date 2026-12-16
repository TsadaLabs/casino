<?php

namespace Tests\Contracts;

use App\Models\CasinoRank;
use App\Models\User;
use App\Models\UserRankProgress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class ProfileWriteTest extends WriteContractCase
{
    public function test_profile_and_ranks_create_refresh_and_reuse_progress(): void
    {
        config(['app.frontend_app_url' => 'https://app.example.test']);
        $fixed = '2025-01-01 10:00:00';
        CasinoRank::query()->update(['created_at' => $fixed, 'updated_at' => $fixed]);
        $user = User::factory()->create([
            'email' => 'rank@example.test', 'username' => 'rank_fixture', 'role' => 'player',
            'email_verified_at' => $fixed,
        ]);
        $token = $user->createToken('fixture');
        $this->assertDatabaseCount('user_rank_progress', 0);
        foreach (['me', 'ranks/me', 'me'] as $step => $path) {
            if ($step === 1) {
                UserRankProgress::where('user_id', $user->id)->update(['lifetime_xp' => 1350]);
            }
            $uri = '/api/player/'.$path;
            if (getenv('WRITE_TEST_TARGET') === 'go') {
                $response = Http::acceptJson()->withoutRedirecting()->timeout(6)->withToken($token->plainTextToken)
                    ->get('http://write-pilot:8091'.$uri);
                $this->assertSame(200, $response->status());
                $body = $response->json();
            } else {
                $body = $this->withToken($token->plainTextToken)->getJson($uri)->assertOk()->json();
            }
            DB::purge('pgsql');
            $this->assertNotNull($token->accessToken->fresh()->last_used_at);
            $progress = UserRankProgress::query()->sole();
            $this->assertSame($user->id, $progress->user_id);
            $rank = &$body['data'];
            if ($path === 'me') {
                $rank = &$body['data']['user']['rank'];
            }
            $this->assertSame($step ? 'silver' : 'bronze', $rank['current_rank']['code']);
            $this->assertSame($progress->rank_id, $rank['current_rank']['id']);
            $this->assertSame($progress->rank_assigned_at->toISOString(), $rank['rank_assigned_at']);
            $rank['rank_assigned_at'] = '<checked>';
            unset($rank);
            $this->recordResults('profile-'.$step, ['response' => $body, 'progress' => $progress->only(['user_id', 'lifetime_xp', 'rank_id'])]);
        }
    }
}
