<?php

namespace App\Support\Banners;

final class BannerStatus
{
    public const DRAFT = 'draft';
    public const ACTIVE = 'active';
    public const INACTIVE = 'inactive';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::DRAFT,
            self::ACTIVE,
            self::INACTIVE,
        ];
    }
}
