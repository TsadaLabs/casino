<?php

namespace Tests\Feature;

use App\Models\User;
use App\Settings\SecuritySettings;
use App\Support\Events\EventType;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class AdminSecuritySettingsTest extends TestCase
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

    public function test_guest_cannot_access_security_settings(): void
    {
        $this->getJson('/api/admin/settings/security')->assertUnauthorized();
    }

    public function test_non_admin_cannot_access_security_settings(): void
    {
        $player = User::factory()->create([
            'role' => 'player',
        ]);

        Sanctum::actingAs($player);

        $this->getJson('/api/admin/settings/security')->assertForbidden();
    }

    public function test_admin_can_read_security_settings(): void
    {
        $this->actingAsAdmin();

        $response = $this->getJson('/api/admin/settings/security');

        $response->assertOk();
        $response->assertJsonPath('data.registration_flow', SecuritySettings::REGISTRATION_FLOW_EMAIL);
        $response->assertJsonPath('data.require_player_email_verification', false);
    }

    public function test_admin_can_update_security_settings(): void
    {
        $admin = $this->actingAsAdmin();

        $response = $this->putJson('/api/admin/settings/security', [
            'registration_flow' => SecuritySettings::REGISTRATION_FLOW_PHONE,
            'require_player_email_verification' => true,
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.registration_flow', SecuritySettings::REGISTRATION_FLOW_PHONE);
        $response->assertJsonPath('data.require_player_email_verification', true);

        $settings = app(SecuritySettings::class);
        $this->assertSame(SecuritySettings::REGISTRATION_FLOW_PHONE, $settings->registration_flow);
        $this->assertTrue($settings->require_player_email_verification);

        $this->assertDatabaseHas('events', [
            'event_type' => EventType::SECURITY_SETTINGS_UPDATED,
            'user_id' => $admin->id,
            'source' => 'admin_security_settings_controller',
        ]);
    }

    public function test_registration_flow_must_be_supported(): void
    {
        $this->actingAsAdmin();

        $this->putJson('/api/admin/settings/security', [
            'registration_flow' => 'username',
            'require_player_email_verification' => false,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('registration_flow');
    }
}
