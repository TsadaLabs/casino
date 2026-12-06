<?php

namespace Tests\Feature;

use App\Jobs\SyncGamingDbxCatalogJob;
use App\Models\Provider;
use App\Models\ProviderCredential;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class AdminGamingDbxProviderTest extends TestCase
{
    use RefreshAllDatabases;

    private function actingAsAdmin(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
    }

    private function createProvider(bool $isActive = false): Provider
    {
        $provider = Provider::query()->where('slug', 'gamingdbx')->firstOrFail();
        $provider->update([
            'name' => 'GamingDBX',
            'type' => Provider::TYPE_CATALOG,
            'is_active' => $isActive,
            'config' => [
                'gamingdbx' => [
                    'base_url' => 'https://api.gamingdbx.example.test/v1/catalog',
                    'timeout' => 15,
                    'verify_ssl' => true,
                ],
            ],
        ]);

        return $provider->refresh();
    }

    public function test_admin_can_save_and_rotate_encrypted_api_key_without_exposing_it(): void
    {
        $this->actingAsAdmin();
        $provider = $this->createProvider();

        $response = $this->putJson('/api/admin/providers/'.$provider->id, [
            'is_active' => true,
            'config' => [
                'gamingdbx' => [
                    'base_url' => 'https://api.gamingdbx.example.test/v1/catalog',
                    'api_key' => 'first-secret-key',
                    'timeout' => 20,
                    'verify_ssl' => true,
                ],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('data.config.gamingdbx.api_key_configured', true)
            ->assertJsonMissingPath('data.config.gamingdbx.api_key');

        $credential = ProviderCredential::query()->where('provider_id', $provider->id)->firstOrFail();
        $this->assertSame('first-secret-key', $credential->value);
        $this->assertNotSame('first-secret-key', DB::table('provider_credentials')->where('id', $credential->id)->value('value'));

        $this->putJson('/api/admin/providers/'.$provider->id, [
            'config' => [
                'gamingdbx' => [
                    'base_url' => 'https://api.gamingdbx.example.test/v1/catalog',
                    'api_key' => 'rotated-secret-key',
                    'timeout' => 20,
                    'verify_ssl' => true,
                ],
            ],
        ])->assertOk();

        $this->assertSame('rotated-secret-key', $credential->refresh()->value);
    }

    public function test_provider_cannot_be_enabled_without_api_key(): void
    {
        $this->actingAsAdmin();
        $provider = $this->createProvider();

        $this->putJson('/api/admin/providers/'.$provider->id, [
            'is_active' => true,
            'config' => [
                'gamingdbx' => [
                    'base_url' => 'https://api.gamingdbx.example.test/v1/catalog',
                    'timeout' => 15,
                    'verify_ssl' => true,
                ],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('config.gamingdbx.api_key');
    }

    public function test_admin_can_test_connection_and_start_full_sync(): void
    {
        Queue::fake();
        $this->actingAsAdmin();
        $provider = $this->createProvider(true);
        ProviderCredential::query()->create([
            'provider_id' => $provider->id,
            'name' => 'api_key',
            'value' => 'secret-key',
        ]);

        Http::fake([
            'https://api.gamingdbx.example.test/v1/catalog/manifest' => Http::response([
                'data' => [
                    'schema_version' => 1,
                    'studios_count' => 46,
                    'games_count' => 5349,
                    'snapshot_cursor' => 'snapshot-cursor',
                ],
            ]),
        ]);

        $this->postJson('/api/admin/providers/gamingdbx/test')
            ->assertOk()
            ->assertJsonPath('data.schema_version', 1)
            ->assertJsonPath('data.studios_count', 46)
            ->assertJsonPath('data.games_count', 5349);

        Http::assertSent(fn ($request): bool => $request->hasHeader('Authorization', 'Bearer secret-key'));

        $response = $this->postJson('/api/admin/providers/gamingdbx/sync-runs', [
            'mode' => 'full',
        ]);

        $response->assertAccepted()->assertJsonPath('data.status', 'queued');
        Queue::assertPushed(SyncGamingDbxCatalogJob::class);
    }
}
