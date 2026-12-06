<?php

namespace App\Support\Banners;

final class BannerAudience
{
    public const ALL = 'all';
    public const GUESTS = 'guests';
    public const AUTHENTICATED = 'authenticated';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::ALL,
            self::GUESTS,
            self::AUTHENTICATED,
        ];
    }
}
