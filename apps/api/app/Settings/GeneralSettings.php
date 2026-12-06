<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class GeneralSettings extends Settings
{
    public string $name;

    public ?string $horizontal_logo_url;

    public ?string $square_logo_url;

    public static function group(): string
    {
        return 'general';
    }
}
