<?php

namespace Tests\Contracts;

use App\Models\Language;
use App\Models\User;

class AdminLanguageWriteTest extends AdminReferenceWriteCase
{
    protected const RESOURCE = 'languages';

    public function test_one_enabled_default_survives_language_changes(): void
    {
        $player = User::factory()->create(['role' => 'player'])->createToken('fixture')->plainTextToken;
        $token = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $input = ['code' => 'EN', 'locale' => 'en-US', 'name' => 'English', 'is_enabled' => false];
        $this->mutate(null, 'POST', null, $input, 401);
        $this->mutate($player, 'POST', null, $input, 403);
        $this->mutate($token, 'POST', null, ['code' => 'en', 'locale' => 'XX', 'name' => 'Test'], 422);
        $first = $this->mutate($token, 'POST', null, $input, 201);
        $this->assertSame('en', $first['code']);
        $this->assertTrue($first['is_default']);
        $this->assertTrue($first['is_enabled']);
        $this->mutate($token, 'POST', null, ['code' => 'it', 'locale' => 'en-US', 'name' => 'Duplicate'], 422);
        $second = $this->mutate($token, 'POST', null, [
            'code' => 'el', 'locale' => 'el', 'name' => 'Greek', 'native_name' => 'Ελληνικά', 'sort_order' => 5,
        ], 201);
        $this->assertFalse($second['is_default']);
        $this->mutate($token, 'DELETE', $first['id'], [], 422);
        $this->mutate($token, 'PATCH', $first['id'], ['is_enabled' => false], 422);
        $this->mutate($token, 'PUT', $first['id'], ['is_default' => false], 422);
        $this->mutate($token, 'PATCH', $second['id'], ['code' => 'en', 'is_default' => true], 422);
        $this->assertSame($first['id'], Language::where('is_default', true)->sole()->id);
        $updated = $this->mutate($token, 'PATCH', $second['id'], ['is_default' => true, 'is_enabled' => false], 200);
        $this->assertTrue($updated['is_enabled']);
        $this->assertSame($second['id'], Language::where('is_default', true)->sole()->id);
        $this->mutate($token, 'PUT', $second['id'], ['native_name' => null, 'sort_order' => -2], 200);
        $this->mutate($token, 'DELETE', $first['id'], [], 204);
        $this->mutate($token, 'DELETE', $second['id'], [], 422);
        $this->assertDatabaseCount('languages', 1);
    }
}
