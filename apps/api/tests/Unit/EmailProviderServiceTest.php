<?php

namespace Tests\Unit;

use App\Models\Provider;
use App\Services\EmailProviderService;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class EmailProviderServiceTest extends TestCase
{
    use RefreshAllDatabases;

    public function test_it_falls_back_to_default_mailer_when_no_active_email_provider_exists(): void
    {
        config()->set('mail.default', 'log');

        $resolved = app(EmailProviderService::class)->resolveVerificationMailer();

        $this->assertSame('log', $resolved['mailer']);
        $this->assertSame('no_active_email_provider', $resolved['reason']);
        $this->assertNull($resolved['resend_api_key']);
    }

    public function test_it_selects_resend_when_active_email_provider_has_valid_api_key(): void
    {
        Provider::query()->create([
            'name' => 'Resend Provider',
            'slug' => 'resend-provider',
            'type' => Provider::TYPE_EMAIL,
            'is_active' => true,
            'config' => [
                'resend' => [
                    'api_key' => 're_valid_key_123',
                ],
            ],
        ]);

        $resolved = app(EmailProviderService::class)->resolveVerificationMailer();

        $this->assertSame('resend', $resolved['mailer']);
        $this->assertSame('provider_api_key', $resolved['reason']);
        $this->assertSame('re_valid_key_123', $resolved['resend_api_key']);
    }

    public function test_it_falls_back_when_provider_api_key_format_is_invalid(): void
    {
        config()->set('mail.default', 'log');

        Provider::query()->create([
            'name' => 'Resend Provider',
            'slug' => 'resend-provider-invalid',
            'type' => Provider::TYPE_EMAIL,
            'is_active' => true,
            'config' => [
                'resend' => [
                    'api_key' => 'invalid-key',
                ],
            ],
        ]);

        $resolved = app(EmailProviderService::class)->resolveVerificationMailer();

        $this->assertSame('log', $resolved['mailer']);
        $this->assertSame('invalid_api_key_format', $resolved['reason']);
        $this->assertNull($resolved['resend_api_key']);
    }
}
