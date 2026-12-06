<?php

namespace App\Support\Bonus;

final class UserBonusStatus
{
    public const OFFERED = 'offered';
    public const PENDING = 'pending';
    public const ACTIVE = 'active';
    public const COMPLETED = 'completed';
    public const EXPIRED = 'expired';
    public const FORFEITED = 'forfeited';
    public const CANCELLED = 'cancelled';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::OFFERED,
            self::PENDING,
            self::ACTIVE,
            self::COMPLETED,
            self::EXPIRED,
            self::FORFEITED,
            self::CANCELLED,
        ];
    }

    /** @return list<string> */
    public static function terminal(): array
    {
        return [
            self::COMPLETED,
            self::EXPIRED,
            self::FORFEITED,
            self::CANCELLED,
        ];
    }

    public static function isTerminal(string $status): bool
    {
        return in_array($status, self::terminal(), true);
    }
}
