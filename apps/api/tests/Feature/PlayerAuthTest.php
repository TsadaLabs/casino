<?php

namespace Tests\Feature;

use App\Contracts\SmsSender;
use App\Models\Country;
use App\Models\Currency;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\PlayerPasswordlessOtpNotification;
use App\Settings\SecuritySettings;
use App\Support\Events\EventType;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Group;
use Tests\AuthHandoffTestCase;

class PlayerAuthTest extends AuthHandoffTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Currency::factory()->create([
            'code' => 'USDT',
            'is_enabled' => true,
            'is_default' => true,
            'sort_order' => 1,
        ]);
    }

    public function test_public_auth_config_returns_selected_registration_flow(): void
    {
        $settings = app(SecuritySettings::class);
        $settings->registration_flow = SecuritySettings::REGISTRATION_FLOW_PHONE;
        $settings->save();

        $this->getJson('/api/public/auth/config')
            ->assertOk()
            ->assertJsonPath('data.registration_flow', 'phone');
    }

    #[Group('catalog-contract')]
    public function test_email_passwordless_flow_creates_player_only_after_otp(): void
    {
        Notification::fake();

        $start = $this->postJson('/api/player/auth/start', [
            'intent' => 'register',
            'identifier' => 'New.Player@Example.com',
            'terms_accepted' => true,
            'device_name' => 'frontend-web',
        ]);

        $start->assertOk()
            ->assertJsonPath('data.identifier_type', 'email')
            ->assertJsonPath('data.masked_identifier', 'n***@example.com')
            ->assertJsonPath('data.otp_expires_in_seconds', 300)
            ->assertJsonPath('data.resend_available_in_seconds', 30);

        $this->assertDatabaseMissing('users', ['email' => 'new.player@example.com']);

        $otpCode = $this->emailOtpCode();

        $verify = $this->postJson('/api/player/auth/verify', [
            'challenge_id' => $start->json('data.challenge_id'),
            'code' => $otpCode,
        ]);

        $verify->assertOk()
            ->assertJsonPath('data.user.email', 'new.player@example.com')
            ->assertJsonPath('data.user.phone', null)
            ->assertJsonPath('data.user.role', 'player')
            ->assertJsonStructure(['data' => ['token', 'user' => ['wallets']]]);

        $player = User::query()->where('email', 'new.player@example.com')->firstOrFail();
        $this->assertNull($player->password);
        $this->assertNotNull($player->email_verified_at);
        $this->assertNotNull($player->terms_accepted_at);
        $this->assertDatabaseHas('wallets', [
            'user_id' => $player->id,
            'type' => Wallet::TYPE_FUNDS,
        ]);
        $this->assertDatabaseHas('events', [
            'event_type' => EventType::AUTH_PLAYER_REGISTERED,
            'user_id' => $player->id,
            'source' => 'player_passwordless_auth_service',
        ]);

        $this->assertPlayerHandoff($player, $verify);
    }

    public function test_existing_email_player_logs_in_with_otp_without_password(): void
    {
        Notification::fake();

        $player = User::factory()->create([
            'email' => 'existing@example.com',
            'password' => 'old-password',
            'role' => 'player',
        ]);

        $start = $this->postJson('/api/player/auth/start', [
            'intent' => 'login',
            'identifier' => 'existing@example.com',
        ])->assertOk();

        $verify = $this->postJson('/api/player/auth/verify', [
            'challenge_id' => $start->json('data.challenge_id'),
            'code' => $this->emailOtpCode(),
        ]);

        $verify->assertOk()->assertJsonPath('data.user.id', $player->id);
        $this->assertDatabaseHas('events', [
            'event_type' => EventType::AUTH_PLAYER_LOGIN,
            'user_id' => $player->id,
            'source' => 'player_passwordless_auth_service',
        ]);
    }

    public function test_phone_passwordless_flow_normalizes_number_and_creates_player(): void
    {
        $settings = app(SecuritySettings::class);
        $settings->registration_flow = SecuritySettings::REGISTRATION_FLOW_PHONE;
        $settings->save();

        $sms = new class implements SmsSender
        {
            public string $phone = '';

            public string $message = '';

            public function send(string $phone, string $message): void
            {
                $this->phone = $phone;
                $this->message = $message;
            }
        };
        $this->app->instance(SmsSender::class, $sms);

        $start = $this->postJson('/api/player/auth/start', [
            'intent' => 'register',
            'identifier' => '0801 234 5678',
            'terms_accepted' => true,
        ]);

        $start->assertOk()
            ->assertJsonPath('data.identifier_type', 'phone')
            ->assertJsonPath('data.masked_identifier', '+234801***5678');

        $this->assertSame('+2348012345678', $sms->phone);
        preg_match('/\b([0-9]{6})\b/', $sms->message, $matches);

        $verify = $this->postJson('/api/player/auth/verify', [
            'challenge_id' => $start->json('data.challenge_id'),
            'code' => $matches[1] ?? '',
        ]);

        $verify->assertOk()
            ->assertJsonPath('data.user.email', null)
            ->assertJsonPath('data.user.phone', '+2348012345678');

        $player = User::query()->where('phone', '+2348012345678')->firstOrFail();
        $this->assertNull($player->password);
        $this->assertNotNull($player->phone_verified_at);
    }

    public function test_phone_flow_returns_service_unavailable_when_sms_is_not_configured(): void
    {
        $settings = app(SecuritySettings::class);
        $settings->registration_flow = SecuritySettings::REGISTRATION_FLOW_PHONE;
        $settings->save();
        config(['services.termii.api_key' => null]);

        $this->postJson('/api/player/auth/start', [
            'intent' => 'register',
            'identifier' => '0801 234 5678',
            'terms_accepted' => true,
        ])->assertStatus(503);
    }

    public function test_phone_only_player_cannot_request_email_verification(): void
    {
        $player = User::factory()->create([
            'email' => null,
            'phone' => '+2348012345678',
            'phone_verified_at' => now(),
            'role' => 'player',
        ]);

        $this->actingAs($player)
            ->postJson('/api/player/email-verification/request')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_invalid_otp_does_not_create_player(): void
    {
        Notification::fake();

        $start = $this->postJson('/api/player/auth/start', [
            'intent' => 'register',
            'identifier' => 'invalid-code@example.com',
            'terms_accepted' => true,
        ])->assertOk();

        $this->postJson('/api/player/auth/verify', [
            'challenge_id' => $start->json('data.challenge_id'),
            'code' => $this->emailOtpCode() === '000000' ? '000001' : '000000',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('code');

        $this->assertDatabaseMissing('users', ['email' => 'invalid-code@example.com']);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_expired_challenge_denies_resend_and_verification_without_registration(): void
    {
        Notification::fake();
        $challenge = $this->startEmailRegistration();
        $this->travel(301)->seconds();
        $this->postJson('/api/player/auth/resend', ['challenge_id' => $challenge['challenge_id']])
            ->assertUnprocessable()->assertJsonValidationErrors('challenge_id');
        $this->postJson('/api/player/auth/verify', $challenge)
            ->assertUnprocessable()->assertJsonValidationErrors('challenge_id');

        Notification::assertCount(1);
        $this->assertNoRegistration();
    }

    public function test_attempt_limit_consumes_the_challenge_even_when_the_next_code_is_correct(): void
    {
        Notification::fake();
        config(['auth.player_passwordless_otp_max_attempts' => 2]);
        $challenge = $this->startEmailRegistration();
        $wrong = $challenge['code'] === '000000' ? '000001' : '000000';
        for ($i = 0; $i < 2; $i++) {
            $this->postJson('/api/player/auth/verify', ['code' => $wrong] + $challenge)
                ->assertUnprocessable()->assertJsonPath('errors.code.0', 'The verification code is incorrect.');
        }
        $this->postJson('/api/player/auth/verify', $challenge)
            ->assertUnprocessable()->assertJsonPath('errors.code.0', 'Too many invalid attempts. Request a new code.');
        $this->postJson('/api/player/auth/verify', $challenge)
            ->assertUnprocessable()->assertJsonValidationErrors('challenge_id');
        $this->assertNoRegistration();
    }

    public function test_resend_refreshes_expiry_but_cannot_exceed_the_challenge_limit(): void
    {
        Notification::fake();
        config(['auth.player_passwordless_otp_resend_limit' => 1]);
        $challenge = $this->startEmailRegistration();
        $id = ['challenge_id' => $challenge['challenge_id']];
        $this->travel(280)->seconds();
        Notification::fake();
        $this->postJson('/api/player/auth/resend', $id)->assertOk()
            ->assertJsonPath('data.challenge_id', $id['challenge_id'])
            ->assertJsonPath('data.otp_expires_in_seconds', 300);
        $renewed = $this->emailOtpCode();

        $this->travel(31)->seconds();
        $this->postJson('/api/player/auth/resend', $id)->assertUnprocessable()
            ->assertJsonPath('errors.challenge_id.0', 'Resend limit reached. Start again later.');
        Notification::assertCount(1);
        $this->assertNoRegistration();
        $this->postJson('/api/player/auth/verify', $id + ['code' => $renewed])->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertDatabaseCount('wallets', 1);
    }

    public function test_restricted_country_denies_an_already_issued_challenge(): void
    {
        Notification::fake();
        $challenge = $this->startEmailRegistration();
        Country::create(['code' => 'CY', 'name' => 'Cyprus', 'is_enabled' => true, 'is_restricted' => true]);
        $this->travel(31)->seconds();
        $headers = ['CF-IPCountry' => 'CY'];
        $this->postJson('/api/player/auth/resend', ['challenge_id' => $challenge['challenge_id']], $headers)
            ->assertStatus(451)->assertJsonPath('error_code', 'country_blocked');
        $this->postJson('/api/player/auth/verify', $challenge, $headers)
            ->assertStatus(451)->assertJsonPath('error_code', 'country_blocked');

        Notification::assertCount(1);
        $this->assertNoRegistration();
    }

    public function test_admin_email_cannot_obtain_a_player_token_or_be_registered_as_a_player(): void
    {
        Notification::fake();
        $admin = User::factory()->unverified()->create(['role' => 'admin', 'email' => 'challenge@example.test']);
        $challenge = $this->startEmailRegistration();
        $this->postJson('/api/player/auth/verify', $challenge)
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson('/api/player/auth/verify', $challenge)
            ->assertUnprocessable()->assertJsonValidationErrors('challenge_id');
        $this->assertSame('admin', $admin->fresh()->role);
        $this->assertNull($admin->fresh()->email_verified_at);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    private function startEmailRegistration(): array
    {
        $start = $this->postJson('/api/player/auth/start', [
            'intent' => 'register', 'identifier' => 'challenge@example.test', 'terms_accepted' => true,
        ])->assertOk();

        return ['challenge_id' => $start->json('data.challenge_id'), 'code' => $this->emailOtpCode()];
    }

    private function assertNoRegistration(): void
    {
        $this->assertDatabaseMissing('users', ['email' => 'challenge@example.test']);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('wallets', 0);
        $this->assertDatabaseMissing('events', ['event_type' => EventType::OTP_PLAYER_VERIFIED]);
    }

    public function test_reusing_a_verified_challenge_does_not_issue_another_token(): void
    {
        Notification::fake();
        $start = $this->postJson('/api/player/auth/start', [
            'intent' => 'register', 'identifier' => 'once@example.test', 'terms_accepted' => true,
        ])->assertOk();
        $verification = [
            'challenge_id' => $start->json('data.challenge_id'),
            'code' => $this->emailOtpCode(),
        ];
        $this->postJson('/api/player/auth/verify', $verification)->assertOk();
        $this->postJson('/api/player/auth/verify', $verification)->assertUnprocessable();
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_start_route_throttles_different_identifiers_from_the_same_address(): void
    {
        Notification::fake();
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/player/auth/start', [
                'intent' => 'register', 'identifier' => 'throttle-'.$i.'@example.test', 'terms_accepted' => true,
            ])->assertOk();
        }
        $this->postJson('/api/player/auth/start', [
            'intent' => 'register', 'identifier' => 'limit@example.test', 'terms_accepted' => true,
        ])->assertTooManyRequests()->assertHeader('Retry-After');
        Notification::assertCount(10);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_start_requires_terms_acceptance(): void
    {
        $this->postJson('/api/player/auth/start', [
            'intent' => 'register',
            'identifier' => 'terms@example.com',
            'terms_accepted' => false,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('terms_accepted');
    }

    public function test_resend_enforces_cooldown(): void
    {
        Notification::fake();

        $start = $this->postJson('/api/player/auth/start', [
            'intent' => 'register',
            'identifier' => 'resend@example.com',
            'terms_accepted' => true,
        ])->assertOk();

        $this->postJson('/api/player/auth/resend', [
            'challenge_id' => $start->json('data.challenge_id'),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('challenge_id');
    }

    public function test_start_is_rate_limited_per_identifier(): void
    {
        Notification::fake();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/player/auth/start', [
                'intent' => 'register',
                'identifier' => $attempt % 2 ? '  Limited@EXAMPLE.com ' : 'limited@example.com',
                'terms_accepted' => true,
            ])->assertOk();
        }

        $this->postJson('/api/player/auth/start', [
            'intent' => 'register',
            'identifier' => 'limited@example.com',
            'terms_accepted' => true,
        ])->assertTooManyRequests();
    }

    public function test_login_does_not_require_terms_and_does_not_create_an_unknown_account(): void
    {
        Notification::fake();

        $start = $this->postJson('/api/player/auth/start', [
            'intent' => 'login',
            'identifier' => 'missing@example.com',
        ])->assertOk();

        $this->postJson('/api/player/auth/verify', [
            'challenge_id' => $start->json('data.challenge_id'),
            'code' => $this->emailOtpCode(),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('identifier');

        $this->assertDatabaseMissing('users', ['email' => 'missing@example.com']);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_registering_an_existing_player_logs_them_in_and_records_terms(): void
    {
        Notification::fake();

        $player = User::factory()->create([
            'email' => 'returning@example.com',
            'role' => 'player',
            'terms_accepted_at' => null,
        ]);

        $start = $this->postJson('/api/player/auth/start', [
            'intent' => 'register',
            'identifier' => 'returning@example.com',
            'terms_accepted' => true,
        ])->assertOk();

        $this->postJson('/api/player/auth/verify', [
            'challenge_id' => $start->json('data.challenge_id'),
            'code' => $this->emailOtpCode(),
        ])->assertOk()
            ->assertJsonPath('data.user.id', $player->id);

        $this->assertNotNull($player->fresh()->terms_accepted_at);
        $this->assertSame(1, User::query()->where('email', 'returning@example.com')->count());
    }

    public function test_start_requires_an_explicit_auth_intent(): void
    {
        $this->postJson('/api/player/auth/start', [
            'identifier' => 'intent@example.com',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('intent');
    }

    public function test_legacy_password_routes_are_not_available(): void
    {
        $this->postJson('/api/player/login', [
            'email' => 'player@example.com',
            'password' => 'password',
        ])->assertNotFound();

        $this->postJson('/api/player/register', [
            'email' => 'player@example.com',
            'password' => 'password',
        ])->assertNotFound();

        $this->postJson('/api/player/password/forgot', [
            'email' => 'player@example.com',
        ])->assertNotFound();
    }

    private function emailOtpCode(): string
    {
        $otpCode = null;

        Notification::assertSentOnDemand(
            PlayerPasswordlessOtpNotification::class,
            function (PlayerPasswordlessOtpNotification $notification) use (&$otpCode): bool {
                $otpCode = $notification->otpCodeForTesting();

                return true;
            },
        );

        $this->assertIsString($otpCode);

        return $otpCode;
    }
}
