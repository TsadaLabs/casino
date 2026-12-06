<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class WithdrawalSettings extends Settings
{
    public bool $manual_approval_enabled;

    public int $manual_approval_threshold_minor;

    public static function group(): string
    {
        return 'withdrawal';
    }
}
