<?php

namespace Tests\Contracts;

use App\Models\Currency;
use App\Models\User;
use App\Settings\WithdrawalSettings;
use Illuminate\Support\Facades\DB;

class AdminThresholdWriteTest extends AdminReferenceWriteCase
{
    public function test_threshold_setting_uses_default_currency_units_without_executing_a_withdrawal(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $player = User::factory()->create(['role' => 'player'])->createToken('fixture')->plainTextToken;
        $write = function ($token, $step, $enabled, $value, $status, $minor = null): void {
            $input = ['manual_approval_enabled' => $enabled, 'manual_approval_threshold_major' => $value];
            $this->app->forgetInstance(WithdrawalSettings::class);
            $body = $this->adminRequest($token, 'PUT', 'settings/withdrawals', $input, $status);
            $state = DB::table('settings')->where('group', 'withdrawal')->orderBy('name')
                ->pluck('payload', 'name')->map(fn ($row) => json_decode($row, true, flags: JSON_THROW_ON_ERROR))->all();
            if ($minor !== null) {
                $this->assertSame($minor, $state['manual_approval_threshold_minor']);
                $this->assertSame($minor, $body['data']['manual_approval_threshold_minor']);
            }
            $this->recordResults('threshold-'.$step, compact('body', 'state'));
        };
        $write(null, 'guest', true, '10', 401);
        $write($player, 'player', true, '10', 403);
        $write($admin, 'fallback', true, 25.5, 200, 2550);
        $write($admin, 'invalid', 'yes', -1, 422);
        $write($admin, 'empty', null, '', 422);
        $write($admin, 'invalid-precision', true, '0.001', 422);
        $write($admin, 'exponent', true, '1e2', 422);
        Currency::factory()->create(['code' => 'USD', 'sort_order' => 1, 'is_default' => false, 'precision' => 2]);
        $default = Currency::factory()->create(['code' => 'USDT', 'sort_order' => 2, 'is_default' => true, 'precision' => 6]);
        $write($admin, 'six', '1', '0.000001', 200, 1);
        $write($admin, 'too-many', true, '1.0000001', 422);
        $write($admin, 'off', false, '001.234567', 200, 1234567);
        $default->update(['precision' => 0]);
        $write($admin, 'integer', true, '42', 200, 42);
        $write($admin, 'zero', true, '0', 200, 0);
        $this->assertDatabaseCount('withdrawal_requests', 0);
        $this->assertDatabaseCount('ledger_entries', 0);
    }
}
