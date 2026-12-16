<?php

namespace Tests\Contracts;

use App\Models\User;

class AdminPublisherWriteTest extends AdminReferenceWriteCase
{
    protected const RESOURCE = 'publishers';

    public function test_publisher_changes_validate_metadata_and_preserve_omitted_fields(): void
    {
        $token = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $player = User::factory()->create(['role' => 'player'])->createToken('fixture')->plainTextToken;
        $input = ['name' => 'Studio', 'slug' => 'studio', 'website_url' => 'https://studio.example.test',
            'about' => 'Demo', 'social_links' => ['home' => 'https://studio.example.test/social']];
        $this->mutate($player, 'POST', null, $input, 403);
        $this->mutate($token, 'POST', null, ['website_url' => 'invalid'] + $input, 422);
        $created = $this->mutate($token, 'POST', null, $input, 201);
        $this->assertArrayNotHasKey('games_count', $created);
        $id = $created['id'];
        $this->mutate($token, 'POST', null, $input, 422);
        $this->mutate($token, 'PATCH', $id, ['social_links' => 'bad'], 422);
        $result = $this->mutate($token, 'PUT', $id, ['about' => null, 'logo_background_color' => '#000'], 200);
        $this->assertSame(0, $result['games_count']);
        $this->assertNull($result['about']);
        $this->assertSame($input['social_links'], $result['social_links']);
        $this->mutate($token, 'DELETE', $id, [], 204);
        $this->mutate($token, 'DELETE', $id, [], 404);
    }
}
