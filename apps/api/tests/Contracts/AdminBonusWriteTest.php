<?php

namespace Tests\Contracts;

use App\Models\Bonus;
use App\Models\Currency;
use App\Models\User;
use App\Support\Bonus\BonusPolicy;

class AdminBonusWriteTest extends AdminReferenceWriteCase
{
    protected const RESOURCE = 'bonuses';

    protected function relatedState(): array
    {
        return ['deleted' => Bonus::onlyTrashed()->orderBy('id')->pluck('id')->all()];
    }

    public function test_admin_bonus_definitions_keep_omitted_values_and_validate_policy(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $player = User::factory()->create(['role' => 'player'])->createToken('fixture')->plainTextToken;
        $currency = Currency::factory()->create(['code' => 'USD', 'name' => 'Dollar', 'sort_order' => 1]);
        $base = ['name' => ' Fixture ', 'code' => 'Spring.1', 'status' => 'draft', 'type' => 'deposit'];
        $input = ['currency_id' => $currency->id, 'percentage' => '12.75', 'wagering_multiplier' => '1.50',
            'max_bonus_amount_minor' => 9007199254740993, 'min_deposit_amount_minor' => 1000, 'is_claimable' => true,
            'description' => 'Fixture campaign', 'validity_hours' => 48, 'bonus_config_json' => ['steps' => [1, 2]]] + $base;
        $this->mutate(null, 'POST', null, $input, 401);
        $this->mutate($player, 'POST', null, $input, 403);
        foreach ([
            [], ['type' => 'cashback'], ['type' => 'no_deposit'], ['type' => 'free_spins'],
            ['type' => 'free_spins', 'bonus_config_json' => ['spins_count' => 0]],
        ] as $invalid) {
            $this->mutate($admin, 'POST', null, $invalid + $base, 422);
        }
        foreach ([
            ['code' => 'bad code'], ['name' => str_repeat('x', 192)], ['currency_id' => 999999],
            ['amount_minor' => -1], ['percentage' => 'bad'], ['validity_hours' => 0], ['is_claimable' => 'true'],
            ['type' => 'unknown', 'status' => 'invalid'], ['wallet_mode' => 'bad', 'completion_mode' => 'bad'],
            ['bonus_config_json' => 'bad'],
        ] as $invalid) {
            $this->mutate($admin, 'POST', null, $invalid + $input, 422);
        }
        $created = $this->mutate($admin, 'POST', null, $input, 201);
        $id = $created['id'];
        $this->assertSame(9007199254740993, $created['max_bonus_amount_minor']);
        $this->mutate($admin, 'PUT', $id, ['percentage' => null], 422);
        $updated = $this->mutate($admin, 'PUT', $id, ['status' => 'active', 'description' => null], 200);
        $this->assertSame(12.75, $updated['percentage']);
        $this->assertNull($updated['description']);
        $this->assertSame('USD', $updated['currency']['code']);
        $this->mutate($admin, 'POST', $id, [], 200, '/deactivate');
        $this->mutate($admin, 'DELETE', $id, [], 200);
        $this->mutate($admin, 'POST', null, $input, 422);
        $this->mutate($admin, 'PUT', $id, [], 404);
        $this->mutate($admin, 'POST', $id, [], 404, '/deactivate');
        $this->mutate($admin, 'POST', $id, [], 200, '/restore');
        $restored = $this->mutate($admin, 'POST', $id, [], 200, '/restore');
        $this->assertSame('inactive', $restored['status']);
        $this->mutate($admin, 'POST', 999999, [], 404, '/restore');
        $award = $this->mutate($admin, 'POST', null, ['code' => 'Credit', 'type' => 'no_deposit', 'amount_minor' => 123] + $base, 201);
        $this->assertSame(BonusPolicy::WALLET_MODE_BONUS_FIRST, $award['wallet_mode']);
        $this->mutate($admin, 'PUT', $award['id'], ['code' => 'Spring.1'], 422);
        $this->mutate($admin, 'PUT', $award['id'], ['wallet_mode' => null, 'amount_minor' => 0], 200);
        $this->mutate($admin, 'PUT', $award['id'], ['name' => 'Updated'], 200);
        $spins = $this->mutate($admin, 'POST', null, ['code' => 'Spin', 'type' => 'free_spins',
            'bonus_config_json' => ['spins_count' => '10']] + $base, 201);
        $this->mutate($admin, 'PUT', $spins['id'], ['bonus_config_json' => null], 422);
        $this->mutate($admin, 'PUT', $spins['id'], ['name' => 'New name'], 200);
        $this->assertDatabaseCount('user_bonuses', 0);
        $this->assertDatabaseCount('ledger_entries', 0);
    }
}
