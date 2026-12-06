<?php

namespace Tests\Feature;

use App\Models\Provider;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class AdminSlotegratorLimitsTest extends TestCase
{
    use RefreshAllDatabases;

    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);

        return $admin;
    }

    private function createSlotegratorProvider(): Provider
    {
        return Provider::query()->create([
            'name' => 'Slotegrator',
            'slug' => 'slotegrator',
            'type' => Provider::TYPE_GAME,
            'is_active' => true,
            'config' => [
                'slotegrator' => [
                    'base_url' => 'https://slotegrator.example.test/api/index.php/v1',
                    'merchant_id' => 'merchant-id',
                    'merchant_key' => 'merchant-key',
                    'timeout' => 10,
                    'verify_ssl' => false,
                ],
            ],
        ]);
    }

    public function test_guest_cannot_access_slotegrator_limits_endpoints(): void
    {
        $this->getJson('/api/admin/providers/slotegrator/limits')->assertUnauthorized();
        $this->getJson('/api/admin/providers/slotegrator/free-spins')->assertUnauthorized();
    }

    public function test_non_admin_cannot_access_slotegrator_limits_endpoints(): void
    {
        $user = User::factory()->create(['role' => 'player']);
        Sanctum::actingAs($user);

        $this->getJson('/api/admin/providers/slotegrator/limits')->assertForbidden();
        $this->getJson('/api/admin/providers/slotegrator/free-spins')->assertForbidden();
    }

    public function test_admin_can_get_limits_and_freespin_limits(): void
    {
        $this->actingAsAdmin();
        $this->createSlotegratorProvider();

        Http::fake([
            'https://slotegrator.example.test/api/index.php/v1/limits/freespin*' => Http::response([
                [
                    'quantity' => 17,
                    'currency' => 'USD',
                    'providers' => ['Provider1', 'Provider2'],
                ],
            ], 200),
            'https://slotegrator.example.test/api/index.php/v1/limits*' => Http::response([
                [
                    'amount' => '1000.00',
                    'currency' => 'USD',
                    'providers' => ['Provider1', 'Provider2'],
                ],
                [
                    'amount' => '1200.00',
                    'currency' => 'EUR',
                    'providers' => ['Provider3'],
                ],
            ], 200),
        ]);

        $this->getJson('/api/admin/providers/slotegrator/limits')
            ->assertOk()
            ->assertJsonPath('data.0.amount', '1000.00')
            ->assertJsonPath('data.0.currency', 'USD')
            ->assertJsonPath('data.0.providers.0', 'Provider1')
            ->assertJsonPath('data.1.amount', '1200.00')
            ->assertJsonPath('data.1.currency', 'EUR');

        $this->getJson('/api/admin/providers/slotegrator/free-spins')
            ->assertOk()
            ->assertJsonPath('data.0.quantity', 17)
            ->assertJsonPath('data.0.currency', 'USD')
            ->assertJsonPath('data.0.providers.1', 'Provider2');
    }

    public function test_admin_gets_validation_error_when_slotegrator_provider_config_is_missing(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/admin/providers/slotegrator/limits')
            ->assertStatus(422)
            ->assertJsonPath('message', 'Slotegrator provider config is not configured.');

        $this->getJson('/api/admin/providers/slotegrator/free-spins')
            ->assertStatus(422)
            ->assertJsonPath('message', 'Slotegrator provider config is not configured.');
    }

    public function test_admin_gets_bad_gateway_when_slotegrator_upstream_fails(): void
    {
        $this->actingAsAdmin();
        $this->createSlotegratorProvider();

        Http::fake([
            'https://slotegrator.example.test/api/index.php/v1/limits*' => Http::response([
                'message' => 'Provider unavailable',
            ], 500),
        ]);

        $this->getJson('/api/admin/providers/slotegrator/limits')
            ->assertStatus(502)
            ->assertJsonPath('message', 'Failed to load limits from Slotegrator.');
    }
}
