<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Currency;
use App\Settings\WithdrawalSettings;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class AdminWithdrawalSettingsTest extends TestCase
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

    public function test_guest_cannot_access_withdrawal_settings(): void
    {
        $this->getJson('/api/admin/settings/withdrawals')->assertUnauthorized();
    }

    public function test_non_admin_cannot_access_withdrawal_settings(): void
    {
        $player = User::factory()->create([
            'role' => 'player',
        ]);

        Sanctum::actingAs($player);

        $this->getJson('/api/admin/settings/withdrawals')->assertForbidden();
    }

    public function test_admin_can_read_withdrawal_settings(): void
    {
        $this->actingAsAdmin();
        Currency::factory()->create([
            'code' => 'USD',
            'precision' => 2,
            'is_default' => true,
            'is_enabled' => true,
        ]);

        $response = $this->getJson('/api/admin/settings/withdrawals');

        $response->assertOk();
        $response->assertJsonStructure([
            'data' => ['manual_approval_enabled', 'manual_approval_threshold_major', 'manual_approval_threshold_minor', 'default_currency'],
        ]);
    }

    public function test_admin_can_update_withdrawal_settings(): void
    {
        $this->actingAsAdmin();
        Currency::factory()->create([
            'code' => 'USD',
            'precision' => 2,
            'is_default' => true,
            'is_enabled' => true,
        ]);

        $response = $this->putJson('/api/admin/settings/withdrawals', [
            'manual_approval_enabled' => true,
            'manual_approval_threshold_major' => 25.5,
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.manual_approval_enabled', true);
        $response->assertJsonPath('data.manual_approval_threshold_major', 25.5);
        $response->assertJsonPath('data.manual_approval_threshold_minor', 2550);

        $settings = app(WithdrawalSettings::class);

        $this->assertTrue($settings->manual_approval_enabled);
        $this->assertSame(2550, $settings->manual_approval_threshold_minor);
    }

    public function test_update_validates_payload(): void
    {
        $this->actingAsAdmin();
        Currency::factory()->create([
            'code' => 'USD',
            'precision' => 2,
            'is_default' => true,
            'is_enabled' => true,
        ]);

        $response = $this->putJson('/api/admin/settings/withdrawals', [
            'manual_approval_enabled' => 'yes',
            'manual_approval_threshold_major' => -1,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['manual_approval_enabled', 'manual_approval_threshold_major']);
    }
}
