<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\Traits\RefreshAllDatabases;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshAllDatabases;

    public function test_admin_can_login_and_get_token(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@tsadalabs.com',
            'password' => '123456',
            'role' => 'admin',
        ]);

        $response = $this->postJson('/api/admin/login', [
            'email' => 'admin@tsadalabs.com',
            'password' => '123456',
            'device_name' => 'admin-web',
        ]);

        $response->assertOk();
        $response->assertJsonStructure([
            'data' => [
                'token',
                'user' => ['id', 'email', 'role'],
            ],
        ]);
        $response->assertJsonPath('data.user.id', $admin->id);
        $response->assertJsonPath('data.user.role', 'admin');
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_admin_session_returns_only_the_current_verified_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $token = $admin->createToken('test-admin')->plainTextToken;

        $this->withToken($token)->getJson('/api/admin/me')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['data' => ['user' => [
                'id' => $admin->id,
                'email' => $admin->email,
                'role' => 'admin',
            ]]]);
    }

    public function test_admin_session_rejects_a_revoked_token(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $token = $admin->createToken('test-admin');
        $token->accessToken->delete();

        $this->withToken($token->plainTextToken)->getJson('/api/admin/me')->assertUnauthorized();
    }

    public function test_admin_session_rejects_a_player_token(): void
    {
        $player = User::factory()->create(['role' => 'player']);

        $this->withToken($player->createToken('test-player')->plainTextToken)
            ->getJson('/api/admin/me')->assertForbidden();
    }

    public function test_admin_session_rejects_an_unverified_admin(): void
    {
        $admin = User::factory()->unverified()->create(['role' => 'admin']);

        $this->withToken($admin->createToken('test-admin')->plainTextToken)
            ->getJson('/api/admin/me')->assertForbidden();
    }

    public function test_unverified_admin_cannot_login(): void
    {
        User::factory()->unverified()->create([
            'email' => 'admin@tsadalabs.com',
            'password' => '123456',
            'role' => 'admin',
        ]);

        $response = $this->postJson('/api/admin/login', [
            'email' => 'admin@tsadalabs.com',
            'password' => '123456',
        ]);

        $response->assertStatus(403);
        $response->assertJsonPath('message', 'Email verification is required.');
        $response->assertJsonPath('errors.email.0', 'Please verify your email before signing in.');
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_non_admin_cannot_login_via_admin_login(): void
    {
        User::factory()->create([
            'email' => 'player@example.com',
            'password' => '123456',
            'role' => 'player',
        ]);

        $response = $this->postJson('/api/admin/login', [
            'email' => 'player@example.com',
            'password' => '123456',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['email']);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_invalid_password_returns_422_and_no_token_row(): void
    {
        User::factory()->create([
            'email' => 'admin@tsadalabs.com',
            'password' => '123456',
            'role' => 'admin',
        ]);

        $response = $this->postJson('/api/admin/login', [
            'email' => 'admin@tsadalabs.com',
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['email']);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
