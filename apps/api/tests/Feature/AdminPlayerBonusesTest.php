<?php

namespace Tests\Feature;

use App\Models\Bonus;
use App\Models\Currency;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\UserBonus;
use App\Models\Wallet;
use App\Services\UserBonusService;
use App\Support\Bonus\BonusStatus;
use App\Support\Bonus\BonusType;
use App\Support\Bonus\UserBonusStatus;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class AdminPlayerBonusesTest extends TestCase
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

    private function createActiveBonus(Currency $currency, string $code): Bonus
    {
        return Bonus::query()->create([
            'code' => $code,
            'name' => 'Manual '.$code,
            'type' => BonusType::NO_DEPOSIT,
            'status' => BonusStatus::ACTIVE,
            'currency_id' => $currency->id,
            'amount_minor' => 2500,
            'wagering_multiplier' => 20,
            'validity_hours' => 72,
        ]);
    }

    public function test_admin_can_issue_bonus_to_player_and_list_it(): void
    {
        $this->actingAsAdmin();

        $currency = Currency::factory()->create(['code' => 'USD']);
        $player = User::factory()->create(['role' => 'player']);
        $bonus = $this->createActiveBonus($currency, 'MANUAL_USD_25');

        $issueResponse = $this->postJson('/api/admin/players/'.$player->id.'/bonuses', [
            'bonus_id' => $bonus->id,
            'source_type' => 'manual',
            'meta' => ['note' => 'admin issue'],
        ]);

        $issueResponse->assertCreated();
        $issueResponse->assertJsonPath('data.user_id', $player->id);
        $issueResponse->assertJsonPath('data.bonus_id', $bonus->id);
        $issueResponse->assertJsonPath('data.status', UserBonusStatus::ACTIVE);
        $issueResponse->assertJsonPath('data.is_claimable', false);
        $issueResponse->assertJsonPath('data.bonus_amount_minor', 2500);

        $this->assertDatabaseHas('user_bonuses', [
            'user_id' => $player->id,
            'bonus_id' => $bonus->id,
            'currency_id' => $currency->id,
            'status' => UserBonusStatus::ACTIVE,
            'bonus_amount_minor' => 2500,
            'bonus_balance_minor' => 2500,
        ]);

        $this->assertDatabaseHas('wallets', [
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_BONUS_AVAILABLE,
            'balance_minor' => 2500,
        ]);

        $this->assertDatabaseHas('transactions', [
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'transaction_scope' => 'bonus',
            'type' => 'bonus_issue',
            'status' => 'confirmed',
            'amount' => 2500,
        ]);

        $ledger = LedgerEntry::query()
            ->where('entry_type', 'bonus_issue')
            ->where('direction', LedgerEntry::DIRECTION_CREDIT)
            ->first();

        $this->assertNotNull($ledger);
        $this->assertSame(2500, (int) $ledger->amount_minor);

        $listResponse = $this->getJson('/api/admin/players/'.$player->id.'/bonuses');

        $listResponse->assertOk();
        $listResponse->assertJsonCount(1, 'data');
        $listResponse->assertJsonPath('data.0.user_id', $player->id);
        $listResponse->assertJsonPath('data.0.bonus_id', $bonus->id);
        $listResponse->assertJsonPath('data.0.status', UserBonusStatus::ACTIVE);
    }

    public function test_admin_issues_second_non_claimable_bonus_as_pending_when_currency_slot_is_busy(): void
    {
        $this->actingAsAdmin();

        $currency = Currency::factory()->create(['code' => 'EUR']);
        $player = User::factory()->create(['role' => 'player']);

        $firstBonus = $this->createActiveBonus($currency, 'MANUAL_EUR_25');
        $secondBonus = $this->createActiveBonus($currency, 'MANUAL_EUR_50');

        $this->postJson('/api/admin/players/'.$player->id.'/bonuses', [
            'bonus_id' => $firstBonus->id,
        ])->assertCreated();

        $secondIssueResponse = $this->postJson('/api/admin/players/'.$player->id.'/bonuses', [
            'bonus_id' => $secondBonus->id,
        ]);

        $secondIssueResponse->assertCreated();
        $secondIssueResponse->assertJsonPath('data.bonus_id', $secondBonus->id);
        $secondIssueResponse->assertJsonPath('data.status', UserBonusStatus::PENDING);
        $secondIssueResponse->assertJsonPath('data.bonus_balance_minor', 0);

        $this->assertDatabaseCount('user_bonuses', 2);
        $this->assertDatabaseHas('user_bonuses', [
            'user_id' => $player->id,
            'bonus_id' => $firstBonus->id,
            'status' => UserBonusStatus::ACTIVE,
        ]);
        $this->assertDatabaseHas('user_bonuses', [
            'user_id' => $player->id,
            'bonus_id' => $secondBonus->id,
            'status' => UserBonusStatus::PENDING,
            'bonus_balance_minor' => 0,
        ]);
    }

    public function test_claimable_bonus_is_issued_as_offered_without_wallet_credit(): void
    {
        $this->actingAsAdmin();

        $currency = Currency::factory()->create(['code' => 'GBP']);
        $player = User::factory()->create(['role' => 'player']);
        $bonus = Bonus::query()->create([
            'code' => 'CLAIMABLE_WELCOME_GBP',
            'name' => 'Claimable Welcome',
            'type' => BonusType::NO_DEPOSIT,
            'status' => BonusStatus::ACTIVE,
            'currency_id' => $currency->id,
            'amount_minor' => 3000,
            'wagering_multiplier' => 20,
            'validity_hours' => 72,
            'is_claimable' => true,
        ]);

        $issueResponse = $this->postJson('/api/admin/players/'.$player->id.'/bonuses', [
            'bonus_id' => $bonus->id,
            'source_type' => 'manual',
        ]);

        $issueResponse->assertCreated();
        $issueResponse->assertJsonPath('data.status', UserBonusStatus::OFFERED);
        $issueResponse->assertJsonPath('data.is_claimable', true);
        $issueResponse->assertJsonPath('data.bonus_balance_minor', 0);

        $this->assertDatabaseHas('user_bonuses', [
            'user_id' => $player->id,
            'bonus_id' => $bonus->id,
            'status' => UserBonusStatus::OFFERED,
            'is_claimable' => true,
            'bonus_amount_minor' => 3000,
            'bonus_balance_minor' => 0,
        ]);

        $this->assertDatabaseMissing('wallets', [
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_BONUS_AVAILABLE,
        ]);

        $this->assertDatabaseMissing('transactions', [
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'transaction_scope' => 'bonus',
            'type' => 'bonus_issue',
        ]);
    }

    public function test_pending_bonus_is_automatically_activated_when_active_bonus_is_forfeited(): void
    {
        $this->actingAsAdmin();

        $currency = Currency::factory()->create(['code' => 'CAD']);
        $player = User::factory()->create(['role' => 'player']);
        $firstBonus = $this->createActiveBonus($currency, 'MANUAL_CAD_25');
        $secondBonus = $this->createActiveBonus($currency, 'MANUAL_CAD_50');

        $activeUserBonus = app(UserBonusService::class)->issueBonusToUser($firstBonus, $player, [
            'source_type' => 'manual',
        ]);

        $pendingUserBonus = app(UserBonusService::class)->issueBonusToUser($secondBonus, $player, [
            'source_type' => 'manual',
        ]);

        $this->assertSame(UserBonusStatus::ACTIVE, $activeUserBonus->status);
        $this->assertSame(UserBonusStatus::PENDING, $pendingUserBonus->status);

        app(UserBonusService::class)->forfeitBonus(UserBonus::query()->findOrFail($activeUserBonus->id), 'manual_cleanup');

        $this->assertDatabaseHas('user_bonuses', [
            'id' => $activeUserBonus->id,
            'status' => UserBonusStatus::FORFEITED,
        ]);

        $this->assertDatabaseHas('user_bonuses', [
            'id' => $pendingUserBonus->id,
            'status' => UserBonusStatus::ACTIVE,
            'bonus_balance_minor' => 2500,
        ]);

        $this->assertDatabaseHas('wallets', [
            'user_id' => $player->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_BONUS_AVAILABLE,
            'balance_minor' => 2500,
        ]);
    }
}
