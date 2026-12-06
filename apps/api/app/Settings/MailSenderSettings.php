<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class MailSenderSettings extends Settings
{
    public string $domain;

    public string $local_part;

    public string $display_name;

    public static function group(): string
    {
        return 'mail_sender';
    }
}
