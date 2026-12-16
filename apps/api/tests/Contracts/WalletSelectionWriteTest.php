<?php

namespace Tests\Contracts;

use App\Models\Currency;
use App\Models\User;
use App\Models\Wallet;
use App\Services\LedgerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class WalletSelectionWriteTest extends WriteContractCase
{
    public function test_wallet_selection_switches_only_between_owned_funds_wallets(): void
    {
        $user = User::factory()->create(['role' => 'player']);
        $token = $user->createToken('fixture')->plainTextToken;
        $initialCurrency = Currency::factory()->create(['code' => 'OLD']);
        $initial = Wallet::factory()->create(['user_id' => $user->id, 'currency_id' => $initialCurrency->id]);
        $user->update(['selected_wallet_id' => $initial->id]);
        $other = Wallet::factory()->create(['currency_id' => $initialCurrency->id]);
        $currency = Currency::factory()->create([
            'code' => 'FIX', 'name' => 'Fixture', 'symbol' => 'F', 'precision' => 2,
            'is_default' => true, 'is_enabled' => true, 'sort_order' => 10,
        ]);
        $owned = Wallet::factory()->create(['user_id' => $user->id, 'currency_id' => $currency->id]);
        $bonus = Wallet::factory()->create(['user_id' => $user->id, 'currency_id' => $currency->id, 'type' => Wallet::TYPE_BONUS]);
        app(LedgerService::class)->deposit($user->id, $currency->id, Wallet::TYPE_FUNDS, 987, 'fixture-selection');
        foreach ([[$owned->id, 200], [$other->id, 403], [$bonus->id, 422], [999999, 404], [$owned->id, 200]] as $step => [$id, $status]) {
            $uri = "/api/player/wallets/{$id}/select";
            $this->app['auth']->forgetGuards();
            $response = getenv('WRITE_TEST_TARGET') === 'go'
                ? Http::acceptJson()->withoutRedirecting()->timeout(6)->withToken($token)->put('http://write-pilot:8091'.$uri)
                : $this->withToken($token)->putJson($uri);
            $this->assertSame($status, $response->status());
            DB::purge('pgsql');
            $body = $response->json();
            if ($status === 200) {
                $this->assertTrue($body['data']['is_selected']);
                $this->assertSame(987, $body['data']['balance_minor']);
            }
            $selected = $user->fresh()->selected_wallet_id;
            $this->assertSame($owned->id, $selected);
            $this->assertDatabaseCount('ledger_entries', 1);
            $this->recordResults('select-'.$step, compact('status', 'body', 'selected'));
        }
    }
}
