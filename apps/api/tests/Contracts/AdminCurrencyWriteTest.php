<?php

namespace Tests\Contracts;

use App\Models\User;
use App\Models\Wallet;
use App\Services\LedgerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class AdminCurrencyWriteTest extends AdminReferenceWriteCase
{
    protected const RESOURCE = 'currencies';

    protected function relatedState(): array
    {
        // Match wallets by their natural key. Sequence gaps from conflicting
        // inserts and the order of the player scan are not part of this API.
        return [
            'wallets' => DB::table('wallets as w')->join('users as u', 'u.id', '=', 'w.user_id')
                ->select('w.user_id', 'w.currency_id', 'w.type', 'w.balance_minor')
                ->selectRaw('coalesce(u.selected_wallet_id=w.id, false) as selected')
                ->orderBy('w.user_id')->orderBy('w.currency_id')->orderBy('w.type')->get()
                ->map(fn ($row) => (array) $row)->all(),
            'entries' => DB::table('ledger_entries')->count(),
            'transactions' => DB::table('transactions')->count(),
        ];
    }

    public function test_currency_provisioning_preserves_accounts_and_selections(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $token = $admin->createToken('fixture')->plainTextToken;
        $first = User::factory()->create(['role' => 'player']);
        $input = ['code' => 'usd', 'name' => 'Dollar', 'symbol' => '$', 'precision' => 2, 'is_enabled' => false];
        $this->mutate(null, 'POST', null, $input, 401);
        $this->mutate($first->createToken('fixture')->plainTextToken, 'POST', null, $input, 403);
        $this->mutate($token, 'POST', null, ['precision' => 19] + $input, 422);
        $usd = $this->mutate($token, 'POST', null, $input, 201);
        $this->assertSame('USD', $usd['code']);
        $this->assertTrue($usd['is_default']);
        $this->assertTrue($usd['is_enabled']);
        $wallet = $first->wallets()->sole();
        $this->assertSame($wallet->id, $first->fresh()->selected_wallet_id);
        $this->assertSame(Wallet::TYPE_FUNDS, $wallet->type);
        $this->assertSame(0, $wallet->balance_minor);
        $this->mutate($token, 'POST', null, ['code' => 'USD'] + $input, 422);
        $this->mutate($token, 'PATCH', $usd['id'], ['is_enabled' => false], 422);
        $this->mutate($token, 'PUT', $usd['id'], ['is_default' => false], 422);
        $this->mutate($token, 'DELETE', $usd['id'], [], 422);

        app(LedgerService::class)->deposit($first->id, $usd['id'], Wallet::TYPE_FUNDS, 12345, 'fixture-cash');
        if (getenv('WRITE_TEST_TARGET') === 'go') {
            // A pilot-only guard. There is no agreed conversion policy for existing wallets.
            $guard = Http::acceptJson()->withoutRedirecting()->timeout(6)->withToken($token)
                ->patch('http://write-pilot:8091/api/admin/currencies/'.$usd['id'], ['precision' => 3]);
            $this->assertSame(409, $guard->status());
            $this->assertSame(2, $wallet->fresh()->currency->precision);
            $this->assertSame(12345, $wallet->fresh()->balance_minor);
        }
        $second = User::factory()->create(['role' => 'player']);
        $eur = $this->mutate($token, 'POST', null, ['code' => 'eur', 'name' => 'Euro', 'is_enabled' => false], 201);
        $this->assertSame(8, $eur['precision']);
        $this->assertDatabaseCount('wallets', 1);
        $this->mutate($token, 'PATCH', $eur['id'], ['precision' => -1], 422);
        $this->mutate($token, 'PATCH', $eur['id'], ['precision' => 2, 'symbol' => '€'], 200);
        $this->mutate($token, 'PUT', $eur['id'], ['is_enabled' => true], 200);
        $this->assertDatabaseCount('wallets', 3);
        $preferred = $second->wallets()->sole();
        $this->assertSame($eur['id'], $preferred->currency_id);
        $this->assertSame($preferred->id, $second->fresh()->selected_wallet_id);
        $this->mutate($token, 'PATCH', $eur['id'], ['is_default' => true], 200);
        $this->mutate($token, 'DELETE', $usd['id'], [], 422);
        $this->mutate($token, 'PATCH', $usd['id'], ['is_enabled' => false], 200);
        $this->mutate($token, 'PATCH', $usd['id'], ['is_enabled' => true], 200);
        $this->mutate($token, 'PATCH', $usd['id'], ['symbol' => null], 200);
        $this->assertDatabaseCount('wallets', 4);
        $this->assertSame(12345, $wallet->fresh()->balance_minor);
        $this->assertSame($wallet->id, $first->fresh()->selected_wallet_id);
        $this->assertSame($preferred->id, $second->fresh()->selected_wallet_id);
        $this->assertSame(0, $admin->wallets()->count());
        $this->assertDatabaseCount('ledger_entries', 1);
        $unused = $this->mutate($token, 'POST', null, ['code' => 'T0', 'name' => 'Test', 'is_enabled' => false, 'precision' => 0], 201);
        $this->mutate($token, 'DELETE', $unused['id'], [], 204);
    }
}
