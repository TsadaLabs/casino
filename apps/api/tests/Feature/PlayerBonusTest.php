<?php

namespace Tests\Feature;

use App\Models\Bonus;
use App\Models\Currency;
use App\Models\User;
use App\Models\Wallet;
use App\Services\UserBonusService;
use App\Support\Bonus\BonusPolicy;
use App\Support\Bonus\BonusStatus;
use App\Support\Bonus\BonusType;
use App\Support\Bonus\UserBonusStatus;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;
use Tests\Traits\ReadContracts;

class PlayerBonusTest extends TestCase
{
    use ReadContracts;

    private function createActiveNoDepositBonus(Currency $currency): Bonus
    {
        return Bonus::query()->create([
            'code' => 'WELCOME_NODEPOSIT_USD',
            'name' => 'Welcome No Deposit',
            'type' => BonusType::NO_DEPOSIT,
            'status' => BonusStatus::ACTIVE,
            'currency_id' => $currency->id,
            'amount_minor' => 1500,
            'wagering_multiplier' => 20,
            'validity_hours' => 72,
            'wallet_mode' => BonusPolicy::WALLET_MODE_BONUS_FIRST,
            'bonus_mode' => BonusPolicy::BONUS_MODE_STICKY,
            'win_mode' => BonusPolicy::WIN_MODE_LOCK_TO_BONUS,
            'completion_mode' => BonusPolicy::COMPLETION_MODE_RELEASE_LOCKED_WINNINGS_AND_FORFEIT_BONUS_REMAINDER,
        ]);
    }

    #[Group('catalog-contract')]
    public function test_guest_cannot_access_player_bonuses(): void
    {
        $this->contractRead('GET', '/api/player/bonuses', server: ['HTTP_ACCEPT' => 'application/json'])->assertUnauthorized();
    }

    #[Group('catalog-contract')]
    public function test_player_can_list_own_bonuses(): void
    {
        $currency = Currency::factory()->create(['code' => 'USD']);
        $player = User::factory()->create(['role' => 'player']);
        $otherPlayer = User::factory()->create(['role' => 'player']);
        $bonus = $this->createActiveNoDepositBonus($currency);
        $otherBonus = Bonus::query()->create([
            'code' => 'WELCOME_NODEPOSIT_USD_OTHER',
            'name' => 'Welcome No Deposit Other',
            'type' => BonusType::NO_DEPOSIT,
            'status' => BonusStatus::ACTIVE,
            'currency_id' => $currency->id,
            'amount_minor' => 1500,
            'wagering_multiplier' => 20,
            'validity_hours' => 72,
            'wallet_mode' => BonusPolicy::WALLET_MODE_BONUS_FIRST,
            'bonus_mode' => BonusPolicy::BONUS_MODE_STICKY,
            'win_mode' => BonusPolicy::WIN_MODE_LOCK_TO_BONUS,
            'completion_mode' => BonusPolicy::COMPLETION_MODE_RELEASE_LOCKED_WINNINGS_AND_FORFEIT_BONUS_REMAINDER,
        ]);

        app(UserBonusService::class)->issueBonusToUser($bonus, $player, [
            'source_type' => 'manual',
            'meta' => ['note' => 'player bonus test'],
        ]);

        app(UserBonusService::class)->issueBonusToUser($otherBonus, $otherPlayer, [
            'source_type' => 'manual',
        ]);

        $response = $this->contractRead('GET', '/api/player/bonuses', server: [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$player->createToken('contract')->plainTextToken,
        ]);

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.user_id', $player->id);
        $response->assertJsonPath('data.0.bonus.code', 'WELCOME_NODEPOSIT_USD');
        $response->assertJsonPath('data.0.currency.code', 'USD');
        $response->assertJsonPath('data.0.snapshot_json.wallet_mode', BonusPolicy::WALLET_MODE_BONUS_FIRST);
        $response->assertJsonPath('data.0.snapshot_json.win_mode', BonusPolicy::WIN_MODE_LOCK_TO_BONUS);
        $response->assertJsonPath('data.0.is_claimable', false);
        $response->assertJsonPath('data.0.status', UserBonusStatus::ACTIVE);

        $this->app['auth']->forgetGuards();
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->contractRead('GET', '/api/admin/players/'.$player->id.'/bonuses', server: [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$admin->createToken('fixture')->plainTextToken,
        ])->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.user_id', $player->id);
    }

    #[Group('catalog-contract')]
    public function test_claimable_bonus_is_listed_as_offered(): void
    {
        $currency = Currency::factory()->create(['code' => 'EUR']);
        $player = User::factory()->create(['role' => 'player']);
        $bonus = Bonus::query()->create([
            'code' => 'CLAIMABLE_EUR_WELCOME',
            'name' => 'Claimable EUR Welcome',
            'type' => BonusType::NO_DEPOSIT,
            'status' => BonusStatus::ACTIVE,
            'currency_id' => $currency->id,
            'amount_minor' => 2000,
            'wagering_multiplier' => 15,
            'validity_hours' => 48,
            'is_claimable' => true,
        ]);

        app(UserBonusService::class)->issueBonusToUser($bonus, $player, [
            'source_type' => 'manual',
        ]);

        $response = $this->contractRead('GET', '/api/player/bonuses', server: [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$player->createToken('contract')->plainTextToken,
        ]);

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.status', UserBonusStatus::OFFERED);
        $response->assertJsonPath('data.0.is_claimable', true);
        $response->assertJsonPath('data.0.bonus_balance_minor', 0);
        $response->assertJsonPath('data.0.snapshot_json.is_claimable', true);
    }

    #[Group('catalog-contract')]
    public function test_second_non_claimable_bonus_is_listed_as_pending(): void
    {
        $currency = Currency::factory()->create(['code' => 'GBP']);
        $player = User::factory()->create(['role' => 'player']);
        $firstBonus = Bonus::query()->create([
            'code' => 'ACTIVE_GBP_WELCOME',
            'name' => 'Active GBP Welcome',
            'type' => BonusType::NO_DEPOSIT,
            'status' => BonusStatus::ACTIVE,
            'currency_id' => $currency->id,
            'amount_minor' => 1200,
        ]);
        $secondBonus = Bonus::query()->create([
            'code' => 'PENDING_GBP_WELCOME',
            'name' => 'Pending GBP Welcome',
            'type' => BonusType::NO_DEPOSIT,
            'status' => BonusStatus::ACTIVE,
            'currency_id' => $currency->id,
            'amount_minor' => 1800,
        ]);

        app(UserBonusService::class)->issueBonusToUser($firstBonus, $player, [
            'source_type' => 'manual',
        ]);

        app(UserBonusService::class)->issueBonusToUser($secondBonus, $player, [
            'source_type' => 'manual',
        ]);

        $response = $this->contractRead('GET', '/api/player/bonuses', server: [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$player->createToken('contract')->plainTextToken,
        ]);

        $response->assertOk();
        $response->assertJsonCount(2, 'data');
        $response->assertJsonPath('data.0.bonus.code', 'PENDING_GBP_WELCOME');
        $response->assertJsonPath('data.0.status', UserBonusStatus::PENDING);
        $response->assertJsonPath('data.0.bonus_balance_minor', 0);
        $response->assertJsonPath('data.1.bonus.code', 'ACTIVE_GBP_WELCOME');
        $response->assertJsonPath('data.1.status', UserBonusStatus::ACTIVE);
    }

    public function test_player_can_cancel_own_offered_bonus(): void
    {
        $currency = Currency::factory()->create(['code' => 'EUR']);
        $player = User::factory()->create(['role' => 'player']);
        $bonus = Bonus::query()->create([
            'code' => 'CLAIMABLE_CANCEL_EUR',
            'name' => 'Claimable Cancel EUR',
            'type' => BonusType::NO_DEPOSIT,
            'status' => BonusStatus::ACTIVE,
            'currency_id' => $currency->id,
            'amount_minor' => 2000,
            'is_claimable' => true,
        ]);

        $userBonus = app(UserBonusService::class)->issueBonusToUser($bonus, $player, [
            'source_type' => 'manual',
        ]);

        Sanctum::actingAs($player);

        $response = $this->postJson("/api/player/bonuses/{$userBonus->id}/cancel");

        $response->assertOk();
        $response->assertJsonPath('data.status', UserBonusStatus::CANCELLED);

        $this->assertDatabaseHas('user_bonuses', [
            'id' => $userBonus->id,
            'status' => UserBonusStatus::CANCELLED,
            'cancel_reason' => 'player_cancelled',
        ]);
    }

    public function test_cancelling_active_bonus_activates_next_pending_bonus(): void
    {
        $currency = Currency::factory()->create(['code' => 'USD']);
        $player = User::factory()->create(['role' => 'player']);
        $activeBonus = Bonus::query()->create([
            'code' => 'ACTIVE_CANCEL_USD',
            'name' => 'Active Cancel USD',
            'type' => BonusType::NO_DEPOSIT,
            'status' => BonusStatus::ACTIVE,
            'currency_id' => $currency->id,
            'amount_minor' => 1200,
        ]);
        $pendingBonus = Bonus::query()->create([
            'code' => 'PENDING_CANCEL_USD',
            'name' => 'Pending Cancel USD',
            'type' => BonusType::NO_DEPOSIT,
            'status' => BonusStatus::ACTIVE,
            'currency_id' => $currency->id,
            'amount_minor' => 1800,
        ]);

        $activeUserBonus = app(UserBonusService::class)->issueBonusToUser($activeBonus, $player, [
            'source_type' => 'manual',
        ]);
        $pendingUserBonus = app(UserBonusService::class)->issueBonusToUser($pendingBonus, $player, [
            'source_type' => 'manual',
        ]);

        Sanctum::actingAs($player);

        $response = $this->postJson("/api/player/bonuses/{$activeUserBonus->id}/cancel");

        $response->assertOk();
        $response->assertJsonPath('data.status', UserBonusStatus::CANCELLED);

        $this->assertDatabaseHas('user_bonuses', [
            'id' => $activeUserBonus->id,
            'status' => UserBonusStatus::CANCELLED,
        ]);
        $this->assertDatabaseHas('user_bonuses', [
            'id' => $pendingUserBonus->id,
            'status' => UserBonusStatus::ACTIVE,
            'bonus_balance_minor' => 1800,
        ]);
        $this->assertDatabaseHas('wallets', [
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_BONUS_AVAILABLE,
            'balance_minor' => 1800,
        ]);
    }

    public function test_player_cannot_cancel_another_players_bonus(): void
    {
        $currency = Currency::factory()->create(['code' => 'CHF']);
        $owner = User::factory()->create(['role' => 'player']);
        $intruder = User::factory()->create(['role' => 'player']);
        $bonus = Bonus::query()->create([
            'code' => 'OWNER_ONLY_CHF',
            'name' => 'Owner Only CHF',
            'type' => BonusType::NO_DEPOSIT,
            'status' => BonusStatus::ACTIVE,
            'currency_id' => $currency->id,
            'amount_minor' => 1100,
            'is_claimable' => true,
        ]);

        $userBonus = app(UserBonusService::class)->issueBonusToUser($bonus, $owner, [
            'source_type' => 'manual',
        ]);

        Sanctum::actingAs($intruder);

        $this->postJson("/api/player/bonuses/{$userBonus->id}/cancel")
            ->assertNotFound();
    }
}
