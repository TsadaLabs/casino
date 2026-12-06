<?php

namespace App\Support\Bonus;

final class BonusType
{
    public const DEPOSIT = 'deposit';
    public const CASHBACK = 'cashback';
    public const NO_DEPOSIT = 'no_deposit';
    public const FREE_SPINS = 'free_spins';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::DEPOSIT,
            self::CASHBACK,
            self::NO_DEPOSIT,
            self::FREE_SPINS,
        ];
    }

    /** @return list<string> */
    public static function amountOrPercentageRequiredTypes(): array
    {
        return [
            self::DEPOSIT,
            self::CASHBACK,
        ];
    }
}
