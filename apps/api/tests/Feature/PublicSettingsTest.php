<?php

namespace Tests\Feature;

use App\Models\FooterSection;
use App\Settings\SecuritySettings;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class PublicSettingsTest extends CatalogTestCase
{
    public function test_auth_config_only_returns_the_registration_flow(): void
    {
        $settings = app(SecuritySettings::class);
        foreach (['email', 'phone'] as $flow) {
            $settings->registration_flow = $flow;
            $settings->save();
            $this->getJson('/api/public/auth/config')->assertOk()
                ->assertExactJson(['data' => ['registration_flow' => $flow]]);
        }
    }

    public function test_footer_localizes_links_filters_inactive_items_and_keeps_empty_sections(): void
    {
        FooterSection::create(['title' => ['en' => 'Hidden'], 'is_active' => false]);
        FooterSection::create(['title' => ['en' => 'Second'], 'sort_order' => 20]);
        $section = FooterSection::create(['title' => ['en' => 'Support', 'fr' => ' Aide '], 'sort_order' => 1]);
        $section->links()->create([
            'label' => ['en' => 'Email'], 'target' => ['de' => 'help@example.test'], 'link_type' => 'email',
        ]);
        $section->links()->create([
            'label' => ['en' => 'Hidden'], 'target' => ['en' => '/hidden'], 'link_type' => 'internal', 'is_active' => false,
        ]);
        $this->getJson('/api/public/footer?locale=FR')->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('data.0.title', 'Aide')
            ->assertJsonCount(1, 'data.0.links')->assertJsonPath('data.0.links.0.label', 'Email')
            ->assertJsonPath('data.0.links.0.href', 'mailto:help@example.test')
            ->assertJsonPath('data.1.links', []);
        $this->getJson('/api/public/footer?locale=abcdefghijkl')->assertUnprocessable();
    }
}
