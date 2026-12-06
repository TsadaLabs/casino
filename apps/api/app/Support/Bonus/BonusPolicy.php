<?php

namespace App\Support\Bonus;

final class BonusPolicy
{
    public const WALLET_MODE_BONUS_FIRST = 'bonus_first';
    public const WALLET_MODE_CASH_FIRST = 'cash_first';

    public const BONUS_MODE_STICKY = 'sticky';
    public const BONUS_MODE_CONSUMABLE = 'consumable';

    public const WIN_MODE_LOCK_TO_BONUS = 'lock_to_bonus';
    public const WIN_MODE_CREDIT_CASH = 'credit_cash';

    public const COMPLETION_MODE_RELEASE_LOCKED_WINNINGS = 'release_locked_winnings';
    public const COMPLETION_MODE_RELEASE_LOCKED_WINNINGS_AND_FORFEIT_BONUS_REMAINDER = 'release_locked_winnings_and_forfeit_bonus_remainder';
    public const COMPLETION_MODE_RELEASE_BONUS_AND_WINNINGS = 'release_bonus_and_winnings';

    /** @return list<string> */
    public static function walletModes(): array
    {
        return [
            self::WALLET_MODE_BONUS_FIRST,
            self::WALLET_MODE_CASH_FIRST,
        ];
    }

    /** @return list<string> */
    public static function bonusModes(): array
    {
        return [
            self::BONUS_MODE_STICKY,
            self::BONUS_MODE_CONSUMABLE,
        ];
    }

    /** @return list<string> */
    public static function winModes(): array
    {
        return [
            self::WIN_MODE_LOCK_TO_BONUS,
            self::WIN_MODE_CREDIT_CASH,
        ];
    }

    /** @return list<string> */
    public static function completionModes(): array
    {
        return [
            self::COMPLETION_MODE_RELEASE_LOCKED_WINNINGS,
            self::COMPLETION_MODE_RELEASE_LOCKED_WINNINGS_AND_FORFEIT_BONUS_REMAINDER,
            self::COMPLETION_MODE_RELEASE_BONUS_AND_WINNINGS,
        ];
    }

    /**
     * @return array{wallet_mode: string, bonus_mode: string, win_mode: string, completion_mode: string}|array{}
     */
    public static function defaultsForType(string $type): array
    {
        if ($type === BonusType::NO_DEPOSIT) {
            return [
                'wallet_mode' => self::WALLET_MODE_BONUS_FIRST,
                'bonus_mode' => self::BONUS_MODE_STICKY,
                'win_mode' => self::WIN_MODE_LOCK_TO_BONUS,
                'completion_mode' => self::COMPLETION_MODE_RELEASE_LOCKED_WINNINGS_AND_FORFEIT_BONUS_REMAINDER,
            ];
        }

        return [];
    }
}
