<?php

namespace Tests\Unit;

use App\Services\MailSenderSettingsService;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class MailSenderSettingsServiceTest extends TestCase
{
    use RefreshAllDatabases;

    public function test_it_uses_db_settings_for_effective_sender_when_values_are_valid(): void
    {
        config()->set('mail.from.address', 'hello@example.com');
        config()->set('mail.from.name', 'Example Sender');

        $settings = $this->app->make(\App\Settings\MailSenderSettings::class);
        $settings->domain = 'tsadalabs.com';
        $settings->local_part = 'no-reply';
        $settings->display_name = 'Tsada Casino';
        $settings->save();

        $sender = app(MailSenderSettingsService::class)->getEffectiveSender();

        $this->assertSame('db_settings', $sender['source']);
        $this->assertSame('no-reply@tsadalabs.com', $sender['from_address']);
        $this->assertSame('Tsada Casino', $sender['display_name']);
    }

    public function test_it_falls_back_to_env_sender_when_db_settings_are_invalid(): void
    {
        config()->set('mail.from.address', 'fallback@tsadalabs.com');
        config()->set('mail.from.name', 'Fallback Sender');

        $settings = $this->app->make(\App\Settings\MailSenderSettings::class);
        $settings->domain = 'invalid domain';
        $settings->local_part = 'no-reply';
        $settings->display_name = 'Broken Sender';
        $settings->save();

        $sender = app(MailSenderSettingsService::class)->getEffectiveSender();

        $this->assertSame('env_fallback', $sender['source']);
        $this->assertSame('fallback@tsadalabs.com', $sender['from_address']);
        $this->assertSame('Fallback Sender', $sender['display_name']);
    }
}
