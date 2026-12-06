<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class SecuritySettings extends Settings
{
    public const REGISTRATION_FLOW_EMAIL = 'email';

    public const REGISTRATION_FLOW_PHONE = 'phone';

    public string $registration_flow = self::REGISTRATION_FLOW_EMAIL;

    public bool $require_player_email_verification = false;

    public static function group(): string
    {
        return 'security';
    }
}
