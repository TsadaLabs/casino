<?php

namespace Tests\Feature;

use App\Models\Bet;
use App\Models\Currency;
use App\Models\Provider;
use App\Models\RankCurrencyXpRate;
use App\Models\RankXpEntry;
use App\Models\User;
use App\Services\RankService;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class RankSystemTest extends TestCase
{
    use RefreshAllDatabases;

    public function test_player_rank_progress_starts_at_first_rank(): void
    {
        $player = User::factory()->create(['role' => 'player']);

        Sanctum::actingAs($player);

        $response = $this->getJson('/api/player/ranks/me');

        $response->assertOk();
        $response->assertJsonPath('data.lifetime_xp', 0);
        $response->assertJsonPath('data.current_rank.code', 'bronze');
        $response->assertJsonPath('data.current_rank.avatar_path', '/ranks/bronze.png');
        $response->assertJsonPath('data.next_rank.code', 'silver');
        $response->assertJsonPath('data.next_rank.avatar_path', '/ranks/silver.png');
        $this->assertDatabaseHas('user_rank_progress', [
            'user_id' => $player->id,
            'lifetime_xp' => 0,
        ]);
    }

    public function test_bet_awards_xp_once_and_promotes_player(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'USD', 'precision' => 2]);
        $provider = Provider::factory()->create([
            'slug' => Bet::PROVIDER_SLOTEGRATOR,
            'type' => Provider::TYPE_GAME,
        ]);

        RankCurrencyXpRate::query()->create([
            'currency_id' => $currency->id,
            'xp_per_major_unit' => '10',
        ]);

        $bet = Bet::query()->create([
            'provider_id' => $provider->id,
            'player_id' => $player->id,
            'currency_id' => $currency->id,
            'status' => Bet::STATUS_OPEN,
            'is_closed' => false,
            'bet_minor' => 10_000,
            'payout_minor' => 0,
            'meta' => [],
        ]);

        $service = app(RankService::class);
        $progress = $service->awardForBet($bet);
        $progressAfterReplay = $service->awardForBet($bet->refresh());

        $this->assertNotNull($progress);
        $this->assertSame(1000, (int) $progress->lifetime_xp);
        $this->assertSame(1000, (int) $progressAfterReplay?->lifetime_xp);
        $this->assertSame('silver', $progressAfterReplay?->rank?->code);
        $this->assertDatabaseCount('rank_xp_entries', 1);
        $this->assertDatabaseHas('rank_xp_entries', [
            'user_id' => $player->id,
            'bet_id' => $bet->id,
            'xp_delta' => 1000,
            'awarded_wager_minor' => 10_000,
        ]);
    }

    public function test_bet_reprojection_awards_only_new_wager_delta(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'USD', 'precision' => 2]);
        $provider = Provider::factory()->create([
            'slug' => Bet::PROVIDER_SLOTEGRATOR,
            'type' => Provider::TYPE_GAME,
        ]);

        $bet = Bet::query()->create([
            'provider_id' => $provider->id,
            'player_id' => $player->id,
            'currency_id' => $currency->id,
            'status' => Bet::STATUS_OPEN,
            'is_closed' => false,
            'bet_minor' => 500,
            'payout_minor' => 0,
            'meta' => [],
        ]);

        $service = app(RankService::class);
        $service->awardForBet($bet);

        $bet->forceFill(['bet_minor' => 750])->save();
        $progress = $service->awardForBet($bet->refresh());

        $this->assertSame(7, (int) $progress?->lifetime_xp);
        $this->assertSame(7, (int) RankXpEntry::query()->where('bet_id', $bet->id)->value('xp_delta'));
        $this->assertSame(750, (int) RankXpEntry::query()->where('bet_id', $bet->id)->value('awarded_wager_minor'));
    }

    public function test_bet_reprojection_keeps_fractional_xp_progress_across_deltas(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'USD', 'precision' => 2]);
        $provider = Provider::factory()->create([
            'slug' => Bet::PROVIDER_SLOTEGRATOR,
            'type' => Provider::TYPE_GAME,
        ]);

        $bet = Bet::query()->create([
            'provider_id' => $provider->id,
            'player_id' => $player->id,
            'currency_id' => $currency->id,
            'status' => Bet::STATUS_OPEN,
            'is_closed' => false,
            'bet_minor' => 50,
            'payout_minor' => 0,
            'meta' => [],
        ]);

        $service = app(RankService::class);
        $service->awardForBet($bet);

        $bet->forceFill(['bet_minor' => 100])->save();
        $progress = $service->awardForBet($bet->refresh());

        $this->assertSame(1, (int) $progress?->lifetime_xp);
        $this->assertSame(1, (int) RankXpEntry::query()->where('bet_id', $bet->id)->value('xp_delta'));
    }

    public function test_admin_can_create_rank(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/admin/ranks', [
            'code' => 'diamond',
            'name' => 'Diamond',
            'threshold_xp' => 50000,
            'benefits' => ['cashback_percent' => 5],
            'avatar_path' => '/ranks/diamond.png',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.code', 'diamond');
        $response->assertJsonPath('data.avatar_path', '/ranks/diamond.png');
        $response->assertJsonPath(
            'data.avatar_url',
            rtrim((string) config('app.frontend_app_url'), '/').'/ranks/diamond.png',
        );
        $this->assertDatabaseHas('casino_ranks', [
            'code' => 'diamond',
            'threshold_xp' => 50000,
            'avatar_path' => '/ranks/diamond.png',
        ]);
    }
}
