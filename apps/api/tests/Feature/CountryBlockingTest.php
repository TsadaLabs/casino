<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Settings\GeneralSettings;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class CountryBlockingTest extends TestCase
{
    use RefreshAllDatabases;

    protected function setUp(): void
    {
        parent::setUp();

        $settings = app(GeneralSettings::class);
        $settings->name = 'Tsada Casino';
        $settings->square_logo_url = 'https://files.example.com/brand/logo-square.webp';
        $settings->save();
    }

    public function test_public_country_access_returns_the_detected_restricted_country(): void
    {
        Country::query()->create([
            'code' => 'CY',
            'name' => 'Cyprus',
            'is_restricted' => true,
            'is_enabled' => true,
        ]);

        $response = $this->withHeader('CF-IPCountry', 'CY')
            ->getJson('/api/public/country-access');

        $response
            ->assertOk()
            ->assertJsonPath('data.is_allowed', false)
            ->assertJsonPath('data.country_code', 'CY')
            ->assertJsonPath('data.error_code', 'country_blocked')
            ->assertJsonPath('data.error_description', 'Service is unavailable in your country.')
            ->assertJsonPath('data.branding.name', 'Tsada Casino')
            ->assertJsonPath('data.branding.square_logo_url', 'https://files.example.com/brand/logo-square.webp');
    }

    public function test_geo_blocked_player_response_includes_the_detected_country(): void
    {
        Country::query()->create([
            'code' => 'CY',
            'name' => 'Cyprus',
            'is_restricted' => true,
            'is_enabled' => true,
        ]);

        $response = $this->withHeader('CF-IPCountry', 'CY')
            ->postJson('/api/player/auth/start');

        $response
            ->assertStatus(451)
            ->assertJsonPath('error_code', 'country_blocked')
            ->assertJsonPath('country_code', 'CY')
            ->assertJsonPath('branding.name', 'Tsada Casino')
            ->assertJsonPath('branding.square_logo_url', 'https://files.example.com/brand/logo-square.webp');
    }

    public function test_supported_countries_excludes_restricted_and_disabled_countries(): void
    {
        Country::query()->create([
            'code' => 'MT',
            'name' => 'Malta',
            'is_restricted' => false,
            'is_enabled' => true,
        ]);
        Country::query()->create([
            'code' => 'CY',
            'name' => 'Cyprus',
            'is_restricted' => true,
            'is_enabled' => true,
        ]);
        Country::query()->create([
            'code' => 'GB',
            'name' => 'United Kingdom',
            'is_restricted' => false,
            'is_enabled' => false,
        ]);

        $response = $this->getJson('/api/public/countries/supported');

        $response
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'MT')
            ->assertJsonPath('data.0.name', 'Malta');
    }
}
