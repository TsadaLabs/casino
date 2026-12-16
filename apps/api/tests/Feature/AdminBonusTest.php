<?php

namespace Tests\Feature;

use App\Models\Bonus;
use App\Models\Currency;
use App\Models\User;
use App\Support\Bonus\BonusPolicy;
use App\Support\Bonus\BonusStatus;
use App\Support\Bonus\BonusType;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;
use Tests\Traits\ReadContracts;

class AdminBonusTest extends TestCase
{
    use ReadContracts;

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
    private function validPayload(?int $currencyId = null): array
    {
        return [
            'code' => 'WELCOME_100',
            'name' => 'Welcome 100%',
            'description' => 'Welcome package.',
            'type' => BonusType::DEPOSIT,
            'status' => BonusStatus::ACTIVE,
            'currency_id' => $currencyId,
            'amount_minor' => null,
            'percentage' => 100,
            'max_bonus_amount_minor' => 50000,
            'min_deposit_amount_minor' => 2000,
            'wagering_multiplier' => 35,
            'validity_hours' => 168,
            'wallet_mode' => BonusPolicy::WALLET_MODE_CASH_FIRST,
            'bonus_mode' => BonusPolicy::BONUS_MODE_CONSUMABLE,
            'win_mode' => BonusPolicy::WIN_MODE_CREDIT_CASH,
            'completion_mode' => BonusPolicy::COMPLETION_MODE_RELEASE_BONUS_AND_WINNINGS,
            'is_claimable' => true,
            'bonus_config_json' => [
                'campaign' => 'welcome_spring',
            ],
        ];
    }

    public function test_guest_cannot_access_bonus_endpoints(): void
    {
        $this->getJson('/api/admin/bonuses')->assertUnauthorized();
        $this->postJson('/api/admin/bonuses', [])->assertUnauthorized();
        $this->getJson('/api/admin/bonuses/1')->assertUnauthorized();
        $this->putJson('/api/admin/bonuses/1', [])->assertUnauthorized();
        $this->postJson('/api/admin/bonuses/1/deactivate')->assertUnauthorized();
        $this->deleteJson('/api/admin/bonuses/1')->assertUnauthorized();
        $this->postJson('/api/admin/bonuses/1/restore')->assertUnauthorized();
    }

    public function test_non_admin_cannot_access_bonus_endpoints(): void
    {
        $bonus = Bonus::query()->create([
            'code' => 'NO_DEPOSIT_10',
            'name' => 'No Deposit 10',
            'type' => BonusType::NO_DEPOSIT,
            'status' => BonusStatus::ACTIVE,
            'amount_minor' => 1000,
        ]);

        $user = User::factory()->create(['role' => 'player']);
        Sanctum::actingAs($user);

        $this->getJson('/api/admin/bonuses')->assertForbidden();
        $this->postJson('/api/admin/bonuses', [])->assertForbidden();
        $this->getJson('/api/admin/bonuses/'.$bonus->id)->assertForbidden();
        $this->putJson('/api/admin/bonuses/'.$bonus->id, [])->assertForbidden();
        $this->postJson('/api/admin/bonuses/'.$bonus->id.'/deactivate')->assertForbidden();
        $this->deleteJson('/api/admin/bonuses/'.$bonus->id)->assertForbidden();
        $this->postJson('/api/admin/bonuses/'.$bonus->id.'/restore')->assertForbidden();
    }

    public function test_admin_can_create_show_and_update_bonus(): void
    {
        $this->actingAsAdmin();

        $currency = Currency::factory()->create(['code' => 'USD']);

        $createResponse = $this->postJson('/api/admin/bonuses', $this->validPayload($currency->id));
        $createResponse->assertCreated();
        $createResponse->assertJsonPath('data.code', 'WELCOME_100');
        $createResponse->assertJsonPath('data.currency.code', 'USD');
        $createResponse->assertJsonPath('data.wallet_mode', BonusPolicy::WALLET_MODE_CASH_FIRST);
        $createResponse->assertJsonPath('data.bonus_mode', BonusPolicy::BONUS_MODE_CONSUMABLE);
        $createResponse->assertJsonPath('data.win_mode', BonusPolicy::WIN_MODE_CREDIT_CASH);
        $createResponse->assertJsonPath('data.completion_mode', BonusPolicy::COMPLETION_MODE_RELEASE_BONUS_AND_WINNINGS);
        $createResponse->assertJsonPath('data.is_claimable', true);

        $bonusId = (int) $createResponse->json('data.id');

        $showResponse = $this->getJson('/api/admin/bonuses/'.$bonusId);
        $showResponse->assertOk();
        $showResponse->assertJsonPath('data.id', $bonusId);
        $showResponse->assertJsonPath('data.status', BonusStatus::ACTIVE);

        $updateResponse = $this->putJson('/api/admin/bonuses/'.$bonusId, [
            'name' => 'Welcome 110%',
            'percentage' => 110,
            'max_bonus_amount_minor' => 60000,
        ]);

        $updateResponse->assertOk();
        $updateResponse->assertJsonPath('data.name', 'Welcome 110%');
        $updateResponse->assertJsonPath('data.percentage', 110);

        $this->assertDatabaseHas('bonuses', [
            'id' => $bonusId,
            'name' => 'Welcome 110%',
            'max_bonus_amount_minor' => 60000,
        ]);
    }

    public function test_bonus_code_must_be_unique(): void
    {
        $this->actingAsAdmin();

        Bonus::query()->create([
            'code' => 'WELCOME_100',
            'name' => 'Welcome',
            'type' => BonusType::DEPOSIT,
            'status' => BonusStatus::ACTIVE,
            'percentage' => 100,
        ]);

        $response = $this->postJson('/api/admin/bonuses', $this->validPayload());
        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['code']);
    }

    public function test_bonus_type_and_status_must_be_allowed_values(): void
    {
        $this->actingAsAdmin();

        $payload = $this->validPayload();
        $payload['type'] = 'invalid_type';
        $payload['status'] = 'invalid_status';

        $response = $this->postJson('/api/admin/bonuses', $payload);
        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['type', 'status']);
    }

    public function test_bonus_policy_fields_must_be_allowed_values(): void
    {
        $this->actingAsAdmin();

        $payload = $this->validPayload();
        $payload['wallet_mode'] = 'invalid_wallet_mode';
        $payload['bonus_mode'] = 'invalid_bonus_mode';
        $payload['win_mode'] = 'invalid_win_mode';
        $payload['completion_mode'] = 'invalid_completion_mode';

        $response = $this->postJson('/api/admin/bonuses', $payload);
        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['wallet_mode', 'bonus_mode', 'win_mode', 'completion_mode']);
    }

    public function test_no_deposit_bonus_receives_default_policy_values(): void
    {
        $this->actingAsAdmin();

        $response = $this->postJson('/api/admin/bonuses', [
            'code' => 'WELCOME_NODEPOSIT',
            'name' => 'Welcome No Deposit',
            'type' => BonusType::NO_DEPOSIT,
            'status' => BonusStatus::ACTIVE,
            'amount_minor' => 1500,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.wallet_mode', BonusPolicy::WALLET_MODE_BONUS_FIRST);
        $response->assertJsonPath('data.bonus_mode', BonusPolicy::BONUS_MODE_STICKY);
        $response->assertJsonPath('data.win_mode', BonusPolicy::WIN_MODE_LOCK_TO_BONUS);
        $response->assertJsonPath('data.completion_mode', BonusPolicy::COMPLETION_MODE_RELEASE_LOCKED_WINNINGS_AND_FORFEIT_BONUS_REMAINDER);
    }

    public function test_free_spins_bonus_requires_spins_count_in_config(): void
    {
        $this->actingAsAdmin();

        $payload = [
            'code' => 'FS_BAD',
            'name' => 'Free Spins Bad',
            'type' => BonusType::FREE_SPINS,
            'status' => BonusStatus::ACTIVE,
            'bonus_config_json' => [
                'provider_ids' => ['pragmatic'],
            ],
        ];

        $response = $this->postJson('/api/admin/bonuses', $payload);
        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['bonus_config_json']);
    }

    public function test_bonus_config_json_is_persisted(): void
    {
        $this->actingAsAdmin();

        $payload = [
            'code' => 'FS_PRAGMATIC_50',
            'name' => 'Pragmatic 50 FS',
            'type' => BonusType::FREE_SPINS,
            'status' => BonusStatus::DRAFT,
            'bonus_config_json' => [
                'spins_count' => 50,
                'game_ids' => ['sweet_bonanza'],
                'spin_value_minor' => 20,
            ],
        ];

        $response = $this->postJson('/api/admin/bonuses', $payload);
        $response->assertCreated();
        $response->assertJsonPath('data.bonus_config_json.spins_count', 50);

        $this->assertDatabaseHas('bonuses', [
            'code' => 'FS_PRAGMATIC_50',
            'type' => BonusType::FREE_SPINS,
        ]);
    }

    public function test_admin_can_deactivate_soft_delete_and_restore_bonus(): void
    {
        $this->actingAsAdmin();

        $bonus = Bonus::query()->create([
            'code' => 'RELOAD_50_WEEKEND',
            'name' => 'Reload',
            'type' => BonusType::DEPOSIT,
            'status' => BonusStatus::ACTIVE,
            'percentage' => 50,
        ]);

        $deactivateResponse = $this->postJson('/api/admin/bonuses/'.$bonus->id.'/deactivate');
        $deactivateResponse->assertOk();
        $deactivateResponse->assertJsonPath('data.status', BonusStatus::INACTIVE);

        $deleteResponse = $this->deleteJson('/api/admin/bonuses/'.$bonus->id);
        $deleteResponse->assertOk();
        $deleteResponse->assertJsonPath('meta.deleted', true);

        $this->assertSoftDeleted('bonuses', ['id' => $bonus->id]);
        $this->getJson('/api/admin/bonuses/'.$bonus->id)->assertNotFound();

        $restoreResponse = $this->postJson('/api/admin/bonuses/'.$bonus->id.'/restore');
        $restoreResponse->assertOk();
        $restoreResponse->assertJsonPath('data.id', $bonus->id);

        $this->assertDatabaseHas('bonuses', [
            'id' => $bonus->id,
            'deleted_at' => null,
            'status' => BonusStatus::INACTIVE,
        ]);
    }

    #[Group('catalog-contract')]
    public function test_admin_can_filter_bonuses_by_active_status(): void
    {
        $base = '/api/admin/bonuses';
        $this->contractRead('GET', $base, server: ['HTTP_ACCEPT' => 'application/json'])->assertUnauthorized();
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $headers = ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$admin->createToken('fixture')->plainTextToken];
        $read = fn ($suffix) => $this->contractRead('GET', $base.$suffix, server: $headers);

        Bonus::query()->create([
            'code' => 'ACTIVE_ONE',
            'name' => 'Active One',
            'type' => BonusType::DEPOSIT,
            'status' => BonusStatus::ACTIVE,
        ]);

        Bonus::query()->create([
            'code' => 'INACTIVE_ONE',
            'name' => 'Inactive One',
            'type' => BonusType::DEPOSIT,
            'status' => BonusStatus::INACTIVE,
        ]);

        $response = $read('?status='.BonusStatus::ACTIVE.'&per_page=10');
        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.code', 'ACTIVE_ONE');
        $response->assertJsonPath('meta.filters.wallet_mode_options.0', BonusPolicy::WALLET_MODE_BONUS_FIRST);
        $response->assertJsonPath('meta.filters.wallet_mode_options.1', BonusPolicy::WALLET_MODE_CASH_FIRST);
        $response->assertJsonPath('meta.filters.bonus_mode_options.0', BonusPolicy::BONUS_MODE_STICKY);
        $response->assertJsonPath('meta.filters.win_mode_options.0', BonusPolicy::WIN_MODE_LOCK_TO_BONUS);
        $response->assertJsonPath('meta.filters.completion_mode_options.1', BonusPolicy::COMPLETION_MODE_RELEASE_LOCKED_WINNINGS_AND_FORFEIT_BONUS_REMAINDER);

        $currency = Currency::factory()->create(['code' => 'USD']);
        $bonus = Bonus::create(['percentage' => 12.75] + $this->validPayload($currency->id));
        $read('/'.$bonus->id)->assertOk()->assertJsonPath('data.percentage', 12.75)
            ->assertJsonPath('data.currency.code', 'USD')->assertJsonPath('data.bonus_config_json.campaign', 'welcome_spring');
        $read('?type=deposit&currency_id='.$currency->id.'&search=PACKAGE')->assertOk()->assertJsonCount(1, 'data');
        $first = $read('?per_page=1')->assertOk()->assertJsonPath('data.0.code', 'ACTIVE_ONE');
        $second = $read('?per_page=1&cursor='.$first->json('meta.next_cursor'))->assertOk()->assertJsonPath('data.0.code', 'INACTIVE_ONE');
        $read('?per_page=1&cursor='.$second->json('meta.prev_cursor'))->assertOk()->assertJsonPath('data.0.code', 'ACTIVE_ONE');
        foreach (['type=bad', 'status=unknown', 'currency_id=999999'] as $query) {
            $read('?'.$query)->assertUnprocessable();
        }
        $bonus->delete();
        $read('/'.$bonus->id)->assertNotFound();
        $read('?search=package')->assertOk()->assertJsonCount(0, 'data');
    }
}
