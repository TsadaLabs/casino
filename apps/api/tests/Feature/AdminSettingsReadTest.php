<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\FooterSection;
use App\Models\User;
use App\Settings\WithdrawalSettings;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class AdminSettingsReadTest extends CatalogTestCase
{
    public function test_admin_footer_preserves_translations_and_inactive_content(): void
    {
        $path = '/api/admin/settings/footer';
        $this->getJson($path)->assertUnauthorized();
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->withToken($admin->createToken('fixture')->plainTextToken);
        $this->getJson($path)->assertOk()->assertExactJson(['data' => []]);
        FooterSection::create(['title' => ['en' => 'Later'], 'sort_order' => 3]);
        $section = FooterSection::create(['title' => ['en' => 'Help', 'fr' => 'Aide'], 'sort_order' => 1, 'is_active' => false]);
        $section->links()->create(['label' => ['en' => 'About'], 'target' => ['en' => '/about'], 'link_type' => 'internal', 'sort_order' => 2]);
        $section->links()->create(['label' => ['en' => 'Help'], 'target' => ['en' => 'help@example.test'],
            'link_type' => 'email', 'is_active' => false, 'sort_order' => 1]);
        $this->getJson($path)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.title.fr', 'Aide')->assertJsonPath('data.0.is_active', false)
            ->assertJsonPath('data.0.links.0.is_active', false)->assertJsonPath('data.0.links.0.target.en', 'help@example.test')
            ->assertJsonPath('data.1.links', []);
    }

    public function test_admin_settings_are_scoped_and_thresholds_use_the_default_currency_precision(): void
    {
        $base = '/api/admin/settings/';
        $this->getJson($base.'security')->assertUnauthorized();
        $player = User::factory()->create(['role' => 'player']);
        $this->withToken($player->createToken('fixture')->plainTextToken);
        $this->getJson($base.'general')->assertForbidden();
        $this->getJson($base.'withdrawals')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->withToken($admin->createToken('fixture')->plainTextToken);
        $this->getJson($base.'general')->assertOk()->assertJsonMissingPath('data.registration_flow');
        $this->getJson($base.'security')->assertOk()->assertExactJson(['data' => [
            'registration_flow' => 'email', 'require_player_email_verification' => false,
        ]]);
        $this->getJson($base.'withdrawals')->assertOk()->assertJsonPath('data.default_currency', null);
        Currency::factory()->create(['code' => 'EUR', 'is_default' => false, 'sort_order' => 0, 'precision' => 2]);
        Currency::factory()->create(['code' => 'USDT', 'is_default' => true, 'sort_order' => 10, 'precision' => 6]);
        $settings = app(WithdrawalSettings::class);
        $settings->manual_approval_threshold_minor = 1500123;
        $settings->manual_approval_enabled = true;
        $settings->save();
        $this->getJson($base.'withdrawals')->assertOk()
            ->assertJsonPath('data.default_currency.code', 'USDT')
            ->assertJsonPath('data.manual_approval_threshold_minor', 1500123)
            ->assertJsonPath('data.manual_approval_threshold_major', 1.500123);
    }
}
