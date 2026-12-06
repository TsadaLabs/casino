<?php

namespace Tests\Feature;

use App\Models\User;
use App\Settings\GeneralSettings;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class AdminGeneralSettingsTest extends TestCase
{
    use RefreshAllDatabases;

    public function test_guest_and_player_cannot_access_general_settings(): void
    {
        $this->getJson('/api/admin/settings/general')->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create(['role' => 'player']));

        $this->getJson('/api/admin/settings/general')->assertForbidden();
    }

    public function test_admin_can_read_and_update_branding_settings(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $this->getJson('/api/admin/settings/general')
            ->assertOk()
            ->assertJsonPath('data.name', 'Tsada Casino')
            ->assertJsonPath('data.horizontal_logo_url', null)
            ->assertJsonPath('data.square_logo_url', null);

        $this->putJson('/api/admin/settings/general', [
            'horizontal_logo_url' => 'https://files.example.com/brand/logo-horizontal.webp',
            'square_logo_url' => 'https://files.example.com/brand/logo-square.webp',
        ])->assertOk()
            ->assertJsonPath('data.horizontal_logo_url', 'https://files.example.com/brand/logo-horizontal.webp')
            ->assertJsonPath('data.square_logo_url', 'https://files.example.com/brand/logo-square.webp');

        $settings = app(GeneralSettings::class);
        $this->assertSame('https://files.example.com/brand/logo-horizontal.webp', $settings->horizontal_logo_url);
        $this->assertSame('https://files.example.com/brand/logo-square.webp', $settings->square_logo_url);
    }

    public function test_admin_can_clear_branding_settings(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $settings = app(GeneralSettings::class);
        $settings->horizontal_logo_url = 'https://files.example.com/brand/logo-horizontal.webp';
        $settings->square_logo_url = 'https://files.example.com/brand/logo-square.webp';
        $settings->save();

        $this->putJson('/api/admin/settings/general', [
            'horizontal_logo_url' => '',
            'square_logo_url' => null,
        ])->assertOk()
            ->assertJsonPath('data.horizontal_logo_url', null)
            ->assertJsonPath('data.square_logo_url', null);
    }
}
