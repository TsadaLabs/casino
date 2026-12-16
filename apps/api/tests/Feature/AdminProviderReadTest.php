<?php

namespace Tests\Feature;

use App\Models\Provider;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class AdminProviderReadTest extends CatalogTestCase
{
    public function test_admin_provider_reads_mask_secrets_and_report_only_credential_presence(): void
    {
        $base = '/api/admin/providers';
        $marker = bin2hex(random_bytes(16));
        $provider = Provider::factory()->create(['type' => 'game', 'is_active' => false, 'config' => [
            'slotegrator' => ['merchant_id' => 'fixture', 'merchant_key' => $marker, 'timeout' => 8, 'verify_ssl' => false],
            'resend' => ['api_key' => $marker],
            'cpay' => ['public_key' => 'public', 'private_key' => $marker],
            'oauth' => ['provider' => 'google', 'client_secret' => $marker, 'redirect_uri' => null],
            'dummy' => ['mode' => 'manual', 'auto_confirm_deposit' => false],
            'google_tag' => ['tag_id' => 'fixture'],
        ]]);
        $catalog = Provider::factory()->create(['type' => 'catalog', 'config' => [
            'gamingdbx' => ['base_url' => 'https://catalog.example.test', 'timeout' => 10],
        ]]);
        $empty = Provider::factory()->create(['config' => []]);
        $null = Provider::factory()->create(['config' => null]);
        $this->getJson($base)->assertUnauthorized();
        $player = User::factory()->create(['role' => 'player']);
        $this->withToken($player->createToken('fixture')->plainTextToken);
        $this->getJson($base.'/'.$provider->id)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->withToken($admin->createToken('fixture')->plainTextToken);

        $this->getJson($base.'?per_page=101')->assertUnprocessable();
        $this->getJson($base.'/999999')->assertNotFound();
        $initial = $this->getJson($base.'?per_page=1')->assertOk();
        $first = $this->getJson($base.'?per_page=1&cursor='.$initial->json('meta.next_cursor'))->assertOk();
        $this->assertFalse(str_contains($first->getContent(), $marker));
        $first->assertJsonPath('data.0.id', $provider->id)
            ->assertJsonPath('data.0.config.slotegrator.merchant_key', '********')
            ->assertJsonPath('data.0.config.resend.api_key', str_repeat('*', 20))
            ->assertJsonPath('data.0.config.cpay.private_key', '********')
            ->assertJsonPath('data.0.config.oauth.client_secret', '********');
        $this->getJson($base.'?per_page=1&cursor='.$first->json('meta.next_cursor'))
            ->assertOk()->assertJsonPath('data.0.config.gamingdbx.api_key_configured', false);
        $catalog->credentials()->create(['name' => 'api_key', 'value' => $marker]);
        $detail = $this->getJson($base.'/'.$catalog->id)->assertOk();
        $this->assertFalse(str_contains($detail->getContent(), $marker));
        $detail->assertJsonMissingPath('data.credentials')->assertJsonPath('data.config.gamingdbx.api_key_configured', true);
        $this->getJson($base.'/'.$empty->id)->assertOk()->assertJsonPath('data.config', []);
        $this->getJson($base.'/'.$null->id)->assertOk()->assertJsonPath('data.config', null);

        // Deliberately stricter than Laravel for unrecognized legacy fields.
        if (getenv('CATALOG_TEST_TARGET') === 'go') {
            $catalog->update(['config' => [
                'unknown' => ['value' => $marker],
                'oauth' => ['client_id' => ['nested' => $marker], 'unlisted' => $marker],
                'gamingdbx' => ['api_key' => $marker, 'timeout' => 12],
            ]]);
            $safe = $this->getJson($base.'/'.$catalog->id)->assertOk();
            $this->assertFalse(str_contains($safe->getContent(), $marker));
            $safe->assertJsonCount(1, 'data.config')->assertJsonCount(2, 'data.config.gamingdbx')
                ->assertJsonPath('data.config.gamingdbx.timeout', 12)
                ->assertJsonPath('data.config.gamingdbx.api_key_configured', true);
        }
    }
}
