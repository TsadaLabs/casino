<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Settings\GeneralSettings;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

class CountryBlockingTest extends CatalogTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $settings = app(GeneralSettings::class);
        $settings->name = 'Tsada Casino';
        $settings->square_logo_url = 'https://files.example.com/brand/logo-square.webp';
        $settings->save();
    }

    #[Group('catalog-contract')]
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

    #[Group('catalog-contract')]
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

    #[Group('catalog-contract')]
    public function test_public_country_list_and_access_are_independent_of_enabled_status(): void
    {
        Country::create(['code' => 'MT', 'name' => 'Malta', 'sort_order' => 5]);
        Country::create(['code' => 'CY', 'name' => 'Cyprus', 'is_restricted' => true]);
        Country::create(['code' => 'GB', 'name' => 'UK', 'is_enabled' => false, 'is_restricted' => true]);
        $countries = $this->getJson('/api/public/countries')->assertOk();
        $this->assertSame(['CY', 'MT'], array_column($countries->json('data'), 'code'));

        $uri = '/api/public/country-access';
        foreach (['' => null, 'invalid' => null, 'zz' => 'ZZ', 'mt' => 'MT'] as $header => $expected) {
            $this->getJson($uri, ['CF-IPCountry' => $header])->assertOk()
                ->assertJsonPath('data.country_code', $expected)
                ->assertJsonPath('data.is_allowed', true)
                ->assertJsonPath('data.incident_id', null);
        }

        $first = $this->getJson($uri, ['CF-IPCountry' => 'gb'])->assertJsonPath('data.is_allowed', false);
        $second = $this->getJson($uri, ['CF-IPCountry' => 'gb'])->assertJsonPath('data.is_allowed', false);
        $this->assertNotSame($first->json('data.incident_id'), $second->json('data.incident_id'));
    }
}
