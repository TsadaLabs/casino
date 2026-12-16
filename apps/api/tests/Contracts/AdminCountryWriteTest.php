<?php

namespace Tests\Contracts;

use App\Models\User;

class AdminCountryWriteTest extends AdminReferenceWriteCase
{
    protected const RESOURCE = 'countries';

    public function test_admin_country_mutations_validate_roles_and_committed_state(): void
    {
        $player = User::factory()->create(['role' => 'player'])->createToken('fixture')->plainTextToken;
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture');
        $token = $admin->plainTextToken;
        $input = ['code' => 'cy', 'name' => ' Cyprus ', 'phone_code' => '+357', 'is_restricted' => true];
        $this->mutate(null, 'POST', null, $input, 401);
        $this->mutate($player, 'POST', null, $input, 403);
        $this->mutate($token, 'POST', null, [], 422);
        $this->mutate($token, 'POST', null, ['code' => 'X1', 'name' => 'Test'], 422);
        $this->assertDatabaseCount('countries', 0);
        $row = $this->mutate($token, 'POST', null, $input, 201);
        $this->assertSame('CY', $row['code']);
        $this->assertSame('Cyprus', $row['name']);
        $this->assertNotNull($admin->accessToken->fresh()->last_used_at);
        $this->mutate($token, 'POST', null, ['code' => 'CY', 'name' => 'Duplicate'], 422);
        $this->mutate($token, 'PATCH', $row['id'], ['phone_code' => 'bad'], 422);
        $this->mutate($player, 'DELETE', $row['id'], [], 403);
        $changed = $this->mutate($token, 'PUT', $row['id'], ['is_enabled' => false, 'phone_code' => null, 'sort_order' => 3], 200);
        $this->assertTrue($changed['is_restricted']);
        $this->assertNull($changed['phone_code']);
        $this->assertFalse($changed['is_enabled']);
        $this->mutate($token, 'PATCH', $row['id'], ['is_restricted' => false], 200);
        $this->mutate($token, 'DELETE', $row['id'], [], 204);
        $this->mutate($token, 'DELETE', $row['id'], [], 404);
        $this->assertDatabaseCount('countries', 0);
        $admin->accessToken->delete();
        $this->mutate($token, 'POST', null, $input, 401);
    }
}
