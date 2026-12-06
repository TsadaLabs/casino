<?php

namespace Database\Seeders;

use App\Models\Bonus;
use App\Support\Bonus\BonusStatus;
use App\Support\Bonus\BonusType;
use Illuminate\Database\Seeder;

class BonusDemoSeeder extends Seeder
{
    public function run(): void
    {
        $bonuses = [
            [
                'code' => 'WELCOME_100',
                'name' => 'Welcome 100%',
                'description' => '100% welcome bonus with cap and wagering.',
                'type' => BonusType::DEPOSIT,
                'status' => BonusStatus::ACTIVE,
                'currency_id' => null,
                'amount_minor' => null,
                'percentage' => 100,
                'max_bonus_amount_minor' => 50000,
                'min_deposit_amount_minor' => 2000,
                'wagering_multiplier' => 35,
                'validity_hours' => 168,
                'bonus_config_json' => null,
            ],
            [
                'code' => 'RELOAD_50_WEEKEND',
                'name' => 'Weekend Reload 50%',
                'description' => 'Weekend reload bonus for active users.',
                'type' => BonusType::DEPOSIT,
                'status' => BonusStatus::ACTIVE,
                'currency_id' => null,
                'amount_minor' => null,
                'percentage' => 50,
                'max_bonus_amount_minor' => 20000,
                'min_deposit_amount_minor' => 1000,
                'wagering_multiplier' => 25,
                'validity_hours' => 72,
                'bonus_config_json' => [
                    'days' => ['sat', 'sun'],
                ],
            ],
            [
                'code' => 'NO_DEPOSIT_10',
                'name' => 'No Deposit 10',
                'description' => 'No deposit bonus for onboarding.',
                'type' => BonusType::NO_DEPOSIT,
                'status' => BonusStatus::ACTIVE,
                'currency_id' => null,
                'amount_minor' => 1000,
                'percentage' => null,
                'max_bonus_amount_minor' => null,
                'min_deposit_amount_minor' => null,
                'wagering_multiplier' => 40,
                'validity_hours' => 48,
                'bonus_config_json' => null,
            ],
            [
                'code' => 'CASHBACK_10_WEEKLY',
                'name' => 'Weekly Cashback 10%',
                'description' => 'Weekly cashback for net losses.',
                'type' => BonusType::CASHBACK,
                'status' => BonusStatus::ACTIVE,
                'currency_id' => null,
                'amount_minor' => null,
                'percentage' => 10,
                'max_bonus_amount_minor' => null,
                'min_deposit_amount_minor' => null,
                'wagering_multiplier' => 0,
                'validity_hours' => 168,
                'bonus_config_json' => [
                    'period' => 'weekly',
                ],
            ],
            [
                'code' => 'VIP_RELOAD_25',
                'name' => 'VIP Reload 25%',
                'description' => 'Special VIP reload offer.',
                'type' => BonusType::DEPOSIT,
                'status' => BonusStatus::INACTIVE,
                'currency_id' => null,
                'amount_minor' => null,
                'percentage' => 25,
                'max_bonus_amount_minor' => 100000,
                'min_deposit_amount_minor' => 5000,
                'wagering_multiplier' => 20,
                'validity_hours' => 72,
                'bonus_config_json' => [
                    'vip_tier' => 'gold',
                ],
            ],
            [
                'code' => 'FS_PRAGMATIC_50',
                'name' => 'Pragmatic 50 Free Spins',
                'description' => 'Free spins promo for selected Pragmatic slots.',
                'type' => BonusType::FREE_SPINS,
                'status' => BonusStatus::DRAFT,
                'currency_id' => null,
                'amount_minor' => null,
                'percentage' => null,
                'max_bonus_amount_minor' => null,
                'min_deposit_amount_minor' => null,
                'wagering_multiplier' => 30,
                'validity_hours' => 72,
                'bonus_config_json' => [
                    'spins_count' => 50,
                    'provider_ids' => ['pragmatic'],
                    'game_ids' => ['sweet_bonanza', 'gates_of_olympus'],
                    'spin_value_minor' => 20,
                ],
            ],
        ];

        foreach ($bonuses as $bonus) {
            Bonus::query()->updateOrCreate([
                'code' => $bonus['code'],
            ], $bonus);
        }
    }
}
