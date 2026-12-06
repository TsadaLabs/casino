<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserPhoneFieldsTest extends TestCase
{
    use RefreshDatabase;

    public function test_phone_can_be_stored_and_marked_as_verified(): void
    {
        $user = User::factory()->create([
            'phone' => '+2348012345678',
            'phone_verified_at' => null,
        ]);

        $this->assertSame('+2348012345678', $user->phone);
        $this->assertFalse($user->hasVerifiedPhone());

        $this->assertTrue($user->markPhoneAsVerified());

        $user->refresh();

        $this->assertTrue($user->hasVerifiedPhone());
        $this->assertNotNull($user->phone_verified_at);
    }

    public function test_existing_users_can_remain_without_a_phone(): void
    {
        $user = User::factory()->create();

        $this->assertNull($user->phone);
        $this->assertNull($user->phone_verified_at);
    }
}
