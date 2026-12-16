<?php

namespace Tests\Contracts;

use App\Models\Provider;
use App\Models\User;

class AdminProviderWriteTest extends AdminReferenceWriteCase
{
    protected const RESOURCE = 'providers';

    public function test_provider_metadata_and_local_configuration(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $player = User::factory()->create(['role' => 'player'])->createToken('fixture')->plainTextToken;
        $input = ['name' => ' Fixture ', 'slug' => 'local', 'type' => 'payment'];
        $this->mutate(null, 'POST', null, $input, 401);
        $this->mutate($player, 'POST', null, $input, 403);
        $this->mutate($admin, 'POST', null, [], 422);
        foreach ([
            ['type' => 'unknown'], ['name' => str_repeat('a', 256)], ['sort_order' => -1],
            ['is_active' => 'yes'], ['config' => 'bad'], ['slug' => 'gamingdbx'],
            ['config' => ['google_tag' => ['tag_id' => 'invalid value']]],
        ] as $invalid) {
            $this->mutate($admin, 'POST', null, $invalid + $input, 422);
        }
        $provider = $this->mutate($admin, 'POST', null, $input, 201);
        $this->assertTrue($provider['is_active']);
        $this->assertSame(0, $provider['sort_order']);
        $this->assertNull($provider['config']);
        $id = $provider['id'];
        $this->mutate($admin, 'POST', null, $input, 422);
        $this->mutate($player, 'DELETE', $id, [], 403);
        $dummy = ['mode' => 'manual', 'auto_confirm_deposit' => false, 'auto_confirm_withdrawal' => false];
        $this->mutate($admin, 'PATCH', $id, ['config' => ['dummy' => ['mode' => 'bad'] + $dummy]], 422);
        $this->mutate($admin, 'PUT', $id, ['slug' => 'local', 'sort_order' => 3,
            'display_name' => ' Demo ', 'deposit_description' => 'Deposit', 'withdrawal_description' => 'Withdraw',
            'display_icon' => '/fixture.svg', 'config' => ['dummy' => $dummy]], 200);
        $changed = $this->mutate($admin, 'PATCH', $id, ['display_name' => null, 'is_active' => false], 200);
        $this->assertNull($changed['display_name']);
        $this->assertSame('manual', $changed['config']['dummy']['mode']);
        $tag = $this->mutate($admin, 'POST', null, ['name' => 'Tag', 'slug' => 'fixture-tag', 'type' => 'tracking',
            'config' => ['google_tag' => ['tag_id' => 'TEST_TAG-1']]], 201);
        $this->mutate($admin, 'PUT', $tag['id'], ['slug' => 'local'], 422);
        $this->mutate($admin, 'DELETE', $id, [], 204);
        $this->mutate($admin, 'DELETE', $id, [], 404);
        $this->assertDatabaseCount('provider_credentials', 0);
        if (getenv('WRITE_TEST_TARGET') === 'go') {
            $path = 'providers/'.$tag['id'];
            $this->adminRequest($admin, 'PATCH', $path, ['config' => ['unknown' => ['x' => true]]], 409);
            $this->assertSame('TEST_TAG-1', Provider::findOrFail($tag['id'])->config['google_tag']['tag_id']);
            $restricted = Provider::factory()->create(['config' => ['oauth' => ['provider' => 'google']]]);
            $this->adminRequest($admin, 'PUT', 'providers/'.$restricted->id, ['config' => ['dummy' => $dummy]], 409);
            $this->adminRequest($admin, 'DELETE', 'providers/'.$restricted->id, [], 409);
            $this->assertSame($restricted->config, $restricted->fresh()->config);
        }
    }
}
