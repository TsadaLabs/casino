<?php

namespace Tests\Feature;

use App\Models\User;
use App\Settings\MailSenderSettings;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class AdminEmailSenderSettingsTest extends TestCase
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

    public function test_guest_cannot_access_email_sender_settings(): void
    {
        $response = $this->getJson('/api/admin/settings/email-sender');

        $response->assertUnauthorized();
    }

    public function test_guest_non_json_request_returns_unauthorized(): void
    {
        $response = $this->get('/api/admin/settings/email-sender');

        $response->assertUnauthorized();
    }

    public function test_non_admin_cannot_access_email_sender_settings(): void
    {
        $user = User::factory()->create([
            'role' => 'player',
        ]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/admin/settings/email-sender');

        $response->assertForbidden();
    }

    public function test_admin_can_read_email_sender_settings(): void
    {
        $this->actingAsAdmin();

        $response = $this->getJson('/api/admin/settings/email-sender');

        $response->assertOk();
        $response->assertJsonStructure([
            'data' => ['domain', 'local_part', 'display_name', 'from_address', 'source'],
        ]);
    }

    public function test_admin_can_update_email_sender_settings(): void
    {
        $this->actingAsAdmin();

        $response = $this->putJson('/api/admin/settings/email-sender', [
            'domain' => 'tsadalabs.com',
            'local_part' => 'support',
            'display_name' => 'Tsada Support',
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.domain', 'tsadalabs.com');
        $response->assertJsonPath('data.local_part', 'support');
        $response->assertJsonPath('data.display_name', 'Tsada Support');
        $response->assertJsonPath('data.from_address', 'support@tsadalabs.com');
        $response->assertJsonPath('data.source', 'db_settings');

        $settings = app(MailSenderSettings::class);

        $this->assertSame('tsadalabs.com', $settings->domain);
        $this->assertSame('support', $settings->local_part);
        $this->assertSame('Tsada Support', $settings->display_name);
    }

    public function test_update_validates_domain_and_local_part(): void
    {
        $this->actingAsAdmin();

        $response = $this->putJson('/api/admin/settings/email-sender', [
            'domain' => 'https://invalid-domain',
            'local_part' => 'with space',
            'display_name' => 'Sender',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['domain', 'local_part']);
    }
}
