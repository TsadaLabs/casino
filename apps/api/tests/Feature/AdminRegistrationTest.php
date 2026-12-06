<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Provider;
use App\Notifications\AdminRegistrationOtpNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Tests\Traits\RefreshAllDatabases;
use Tests\TestCase;

class AdminRegistrationTest extends TestCase
{
    use RefreshAllDatabases;

    public function test_admin_registration_returns_404_when_demo_mode_is_disabled(): void
    {
        config()->set('app.demo_mode_enabled', false);

        $response = $this->postJson('/api/admin/register', [
            'email' => 'demo-admin@example.com',
            'password' => 'password123',
        ]);

        $response->assertNotFound();
    }

    public function test_admin_can_register_in_demo_mode_and_receives_verification_notification(): void
    {
        config()->set('app.demo_mode_enabled', true);
        config()->set('mail.default', 'log');
        Notification::fake();

        $response = $this->postJson('/api/admin/register', [
            'email' => 'demo-admin@example.com',
            'password' => 'password123',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.requires_otp_verification', true);
        $response->assertJsonPath('data.resend_available_in_seconds', 60);

        $admin = User::query()->where('email', 'demo-admin@example.com')->first();

        $this->assertNotNull($admin);
        $this->assertSame('admin', $admin->role);
        $this->assertNull($admin->email_verified_at);

        Notification::assertSentTo($admin, AdminRegistrationOtpNotification::class, function (AdminRegistrationOtpNotification $notification) use ($admin): bool {
            return $notification->toMail($admin)->mailer === 'log';
        });

        $payload = Cache::get('admin_registration_otp:' . sha1('demo-admin@example.com'));
        $this->assertIsArray($payload);
        $this->assertArrayHasKey('code_hash', $payload);
    }

    public function test_admin_registration_uses_resend_when_active_provider_has_api_key(): void
    {
        config()->set('app.demo_mode_enabled', true);
        config()->set('mail.default', 'log');

        Provider::query()->create([
            'name' => 'Resend Email Provider',
            'slug' => 'resend-email-provider',
            'type' => Provider::TYPE_EMAIL,
            'is_active' => true,
            'config' => [
                'resend' => [
                    'api_key' => 're_test_mailer_key',
                ],
            ],
        ]);

        Notification::fake();

        $response = $this->postJson('/api/admin/register', [
            'email' => 'resend-admin@example.com',
            'password' => 'password123',
        ]);

        $response->assertCreated();

        $admin = User::query()->where('email', 'resend-admin@example.com')->firstOrFail();

        Notification::assertSentTo($admin, AdminRegistrationOtpNotification::class, function (AdminRegistrationOtpNotification $notification) use ($admin): bool {
            return $notification->toMail($admin)->mailer === 'resend';
        });
    }

    public function test_admin_can_verify_otp_and_receive_token(): void
    {
        config()->set('app.demo_mode_enabled', true);
        config()->set('mail.default', 'log');
        Notification::fake();

        $otpCode = null;

        $registrationResponse = $this->postJson('/api/admin/register', [
            'email' => 'demo-admin@example.com',
            'password' => 'password123',
        ]);

        $registrationResponse->assertCreated();

        $admin = User::query()->where('email', 'demo-admin@example.com')->firstOrFail();
        Notification::assertSentTo($admin, AdminRegistrationOtpNotification::class, function (AdminRegistrationOtpNotification $notification) use (&$otpCode): bool {
            $otpCode = $notification->otpCodeForTesting();

            return true;
        });

        $this->assertIsString($otpCode);

        $verifyResponse = $this->postJson('/api/admin/verify-otp', [
            'email' => 'demo-admin@example.com',
            'code' => $otpCode,
            'device_name' => 'admin-web',
        ]);

        $verifyResponse->assertOk();
        $verifyResponse->assertJsonStructure([
            'data' => [
                'token',
                'user' => ['id', 'email', 'role'],
            ],
        ]);
        $verifyResponse->assertJsonPath('data.user.id', $admin->id);
        $verifyResponse->assertJsonPath('data.user.role', 'admin');

        $admin->refresh();
        $this->assertNotNull($admin->email_verified_at);

        $reuseResponse = $this->postJson('/api/admin/verify-otp', [
            'email' => 'demo-admin@example.com',
            'code' => $otpCode,
        ]);

        $reuseResponse->assertStatus(422);
        $reuseResponse->assertJsonValidationErrors(['code']);
    }

    public function test_verify_endpoint_rejects_unknown_code(): void
    {
        config()->set('app.demo_mode_enabled', true);

        User::factory()->unverified()->create([
            'email' => 'demo-admin@example.com',
            'password' => 'password123',
            'role' => 'admin',
        ]);

        $response = $this->postJson('/api/admin/verify-otp', [
            'email' => 'demo-admin@example.com',
            'code' => '111111',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['code']);
    }

    public function test_resend_endpoint_enforces_cooldown_and_daily_limit(): void
    {
        config()->set('app.demo_mode_enabled', true);
        config()->set('auth.admin_registration_otp_resend_cooldown_seconds', 60);
        config()->set('auth.admin_registration_otp_resend_limit_per_day', 2);
        config()->set('mail.default', 'log');
        Notification::fake();

        $this->postJson('/api/admin/register', [
            'email' => 'resend-limit@example.com',
            'password' => 'password123',
        ])->assertCreated();

        $firstResend = $this->postJson('/api/admin/resend-otp', [
            'email' => 'resend-limit@example.com',
        ]);

        $firstResend->assertStatus(429);
        $firstResend->assertJsonPath('error_code', 'OTP_COOLDOWN');

        $payload = Cache::get('admin_registration_otp:' . sha1('resend-limit@example.com'));
        $this->assertIsArray($payload);
        $payload['last_sent_at'] = now()->subSeconds(61)->timestamp;
        Cache::put('admin_registration_otp:' . sha1('resend-limit@example.com'), $payload, now()->addMinutes(10));

        $secondResend = $this->postJson('/api/admin/resend-otp', [
            'email' => 'resend-limit@example.com',
        ]);
        $secondResend->assertOk();

        $payload = Cache::get('admin_registration_otp:' . sha1('resend-limit@example.com'));
        $this->assertIsArray($payload);
        $payload['last_sent_at'] = now()->subSeconds(61)->timestamp;
        Cache::put('admin_registration_otp:' . sha1('resend-limit@example.com'), $payload, now()->addMinutes(10));

        $thirdResend = $this->postJson('/api/admin/resend-otp', [
            'email' => 'resend-limit@example.com',
        ]);
        $thirdResend->assertOk();

        $payload = Cache::get('admin_registration_otp:' . sha1('resend-limit@example.com'));
        $this->assertIsArray($payload);
        $payload['last_sent_at'] = now()->subSeconds(61)->timestamp;
        Cache::put('admin_registration_otp:' . sha1('resend-limit@example.com'), $payload, now()->addMinutes(10));

        $limitResponse = $this->postJson('/api/admin/resend-otp', [
            'email' => 'resend-limit@example.com',
        ]);
        $limitResponse->assertStatus(429);
        $limitResponse->assertJsonPath('error_code', 'OTP_RESEND_LIMIT');
    }
}
