<?php

namespace Tests\Contracts;

use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AdminRatesWriteTest extends AdminProviderRequestCase
{
    private const API = 'settings/exchange-rates/sync';

    private const SOURCE = '/api/v3/ticker/price';

    private function syncRates(string $token, string $step, int $seen, int $inserted): void
    {
        $data = $this->adminRequest($token, 'POST', self::API, [], 200)['data'];
        $this->assertSame($seen, $data['stats']['symbols_seen']);
        $this->assertSame($inserted, $data['stats']['rows_inserted']);
        $timestamp = $data['stats']['fetched_at'];
        $this->assertTrue(Carbon::parse($timestamp)->between(now()->subMinute(), now()->addMinute()));
        $data['stats']['fetched_at'] = '<checked>';
        $saved = ExchangeRate::orderBy('id')->get();
        foreach ($saved->take(-$inserted) as $rate) {
            $this->assertSame($timestamp, $rate->fetched_at->toIso8601String());
        }
        if ($inserted > 0) {
            $this->assertSame($timestamp, $data['latest']['last_fetched_at']);
            $data['latest']['last_fetched_at'] = '<checked>';
            foreach ($data['latest']['rates'] as &$item) {
                $this->assertSame($timestamp, $item['fetched_at']);
                $item['fetched_at'] = '<checked>';
            }
            unset($item);
        }
        $this->recordResults('rates-'.$step, ['data' => $data, 'calls' => $this->calls(),
            'history' => $saved->makeHidden(['fetched_at', 'created_at', 'updated_at'])->toArray()]);
    }

    public function test_manual_sync_only_appends_rates_for_enabled_pairs_and_preserves_decimal_text(): void
    {
        config(['services.binance.base_url' => 'http://simulator:8090', 'app.debug' => false]);
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $player = User::factory()->create(['role' => 'player'])->createToken('fixture')->plainTextToken;
        $this->respond(self::SOURCE, [
            ['symbol' => 'btcusdt', 'price' => '61234.55000000'],
            ['symbol' => 'USDTBTC', 'price' => '0.000000000001'],
            ['symbol' => 'BTCUSDT', 'price' => '900719.925474099301'],
            ['symbol' => 'BTCBTC', 'price' => '1'],
            ['symbol' => 'BTCUSD', 'price' => '10'],
            ['symbol' => 'BTCUSDT', 'price' => '-7'],
            ['symbol' => 'BTCUSDT', 'price' => '0'],
            ['symbol' => 'BTCUSDT', 'price' => 'bad'],
            ['symbol' => '', 'price' => '9'], null,
        ]);
        $this->adminRequest(null, 'POST', self::API, [], 401);
        $this->adminRequest($player, 'POST', self::API, [], 403);
        Currency::factory()->create(['code' => 'BTC', 'is_enabled' => true]);
        Currency::factory()->create(['code' => 'USD', 'is_enabled' => false]);
        $this->syncRates($admin, 'insufficient', 0, 0);
        $this->assertSame(0, $this->calls()[self::SOURCE]);
        foreach (['USDT', 'SDT', 'BTCU'] as $code) {
            Currency::factory()->create(['code' => $code, 'is_enabled' => true]);
        }
        $this->syncRates($admin, 'first', 7, 3);
        $this->assertSame('900719.925474099301', ExchangeRate::latest('id')->firstOrFail()->rate);
        $this->syncRates($admin, 'second', 7, 3);
        $this->assertDatabaseCount('exchange_rates', 6);
        $this->respond(self::SOURCE, [], 503);
        $body = $this->adminRequest($admin, 'POST', self::API, [], 500);
        $this->assertSame(5, $this->calls()[self::SOURCE]);
        $this->assertDatabaseCount('exchange_rates', 6);
        $this->recordResults('rates-unavailable', ['body' => $body, 'calls' => $this->calls()]);
        if (getenv('WRITE_TEST_TARGET') === 'go') {
            $this->respond(self::SOURCE, [['symbol' => 'BTCUSDT', 'price' => '1'], ['symbol' => 'BTCUSDT', 'price' => '2']]);
            DB::statement('ALTER TABLE exchange_rates ADD CONSTRAINT test_reject CHECK (rate <> 2) NOT VALID');
            $this->adminRequest($admin, 'POST', self::API, [], 500);
            $this->assertDatabaseCount('exchange_rates', 6);
        }
    }
}
