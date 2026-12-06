<?php

namespace App\Support\Banners;

final class BannerLinkType
{
    public const NONE = 'none';
    public const INTERNAL = 'internal';
    public const EXTERNAL = 'external';
    public const BONUS = 'bonus';
    public const GAME = 'game';
    public const CATEGORY = 'category';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::NONE,
            self::INTERNAL,
            self::EXTERNAL,
            self::BONUS,
            self::GAME,
            self::CATEGORY,
        ];
    }
}
