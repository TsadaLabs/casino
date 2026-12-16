<?php

namespace Tests\Contracts;

use App\Models\CpayCurrency;
use App\Models\Currency;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AdminCpayRefreshWriteTest extends AdminProviderRequestCase
{
    private const API = 'providers/cpay/currencies/refresh';

    private const FIRST = '/api/public/currency?page=1&limit=200';

    private const SECOND = '/api/public/currency?page=2&limit=200';

    private function refresh(?string $token, string $step, int $status): array
    {
        $body = $this->adminRequest($token, 'POST', self::API, [], $status);
        $stored = CpayCurrency::orderBy('id')->get()->keyBy('id');
        if ($status === 200) {
            foreach ($body['data'] as &$item) {
                $saved = $stored->get($item['id']);
                $this->assertSame($saved->last_synced_at->toISOString(), $item['last_synced_at']);
                $item['last_synced_at'] = '<checked>';
            }
            unset($item);
        }
        $this->recordResults('cpay-refresh-'.$step, ['response' => $body, 'calls' => $this->calls(),
            'cache' => $stored->makeHidden(['last_synced_at', 'created_at', 'updated_at'])->toArray(),
            'routes' => ProviderCurrencyRoute::orderBy('id')->pluck('cpay_currency_id', 'id')->all()]);

        return $body;
    }

    public function test_admin_refresh_reconciles_currency_mappings_only_after_all_pages_arrive(): void
    {
        config(['app.debug' => false]);
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $player = User::factory()->create(['role' => 'player'])->createToken('fixture')->plainTextToken;
        $this->refresh(null, 'guest', 401);
        $this->refresh($player, 'player', 403);
        $this->refresh($admin, 'missing', 404);
        $provider = Provider::factory()->create(['slug' => 'cpay', 'type' => Provider::TYPE_PAYMENT, 'config' => null]);
        $this->refresh($admin, 'unconfigured', 422);
        $provider->update(['config' => ['cpay' => ['base_url' => 'http://simulator:8090', 'public_key' => 'fixture', 'private_key' => bin2hex(random_bytes(32))]]]);
        $currency = Currency::factory()->create(['code' => 'USDT']);
        $route = fn ($network, $id, $meta = null) => ProviderCurrencyRoute::create(['provider_id' => $provider->id, 'currency_id' => $currency->id,
            'provider_currency_code' => 'USDT', 'network_code' => $network, 'cpay_currency_id' => $id, 'meta' => $meta]);
        $eth = $route('ERC20', 'old');
        $ambiguous = $route('TRC20', null);
        $pinned = $route('TRX', 'tron-a');
        $custom = $route('custom', null, ['cpay_node_type' => 'BEP20']);
        $missing = $route('unknown', 'old');
        CpayCurrency::create(['cpay_currency_id' => 'old', 'name' => 'Stale']);
        CpayCurrency::create(['cpay_currency_id' => 'eth', 'name' => 'Before']);
        $first = ['data' => ['pages' => 2, 'currencies' => [
            ['_id' => 'eth', 'name' => ' USDT ', 'title' => 'Token', 'currencyType' => 'token', 'nodeType' => 'ethereum',
                'mainCurrency' => 'ETH', 'replenishMinimumValue' => '90071992.54740993', 'decimals' => '6',
                'contractAddress' => ['example' => 'fixture'], 'supportSwap' => true, 'isInCheckout' => true],
            ['_id' => 'tron-a', 'name' => 'USDT', 'nodeType' => 'tron', 'supportMultisend' => true],
        ]]];
        $this->respond(self::FIRST, $first);
        $this->respond(self::SECOND, [], 503);
        $this->refresh($admin, 'failed-page', 500);
        $this->assertSame('old', $eth->fresh()->cpay_currency_id);
        $this->assertSame(2, $this->calls()[self::SECOND]);
        $this->respond(self::SECOND, ['data' => ['pages' => 2, 'currencies' => [
            ['_id' => 'tron-b', 'name' => 'USDT', 'nodeType' => 'trx', 'supportRecurringPayment' => true],
            ['_id' => 'bsc', 'name' => 'USDT', 'nodeType' => 'bsc', 'title' => '   '],
        ]]]);
        $result = $this->refresh($admin, 'two-pages', 200);
        $this->assertSame(4, $result['meta']['summary']['synced_count']);
        $this->assertSame(1, $result['meta']['summary']['deleted_count']);
        $this->assertSame('eth', $eth->fresh()->cpay_currency_id);
        $this->assertNull($ambiguous->fresh()->cpay_currency_id);
        $this->assertSame('tron-a', $pinned->fresh()->cpay_currency_id);
        $this->assertSame('bsc', $custom->fresh()->cpay_currency_id);
        $this->assertNull($missing->fresh()->cpay_currency_id);
        $result = $this->refresh($admin, 'repeat', 200);
        $this->assertSame(0, $result['meta']['summary']['deleted_count']);
        $this->assertDatabaseCount('ledger_entries', 0);
        if (getenv('WRITE_TEST_TARGET') === 'go') {
            $this->respond(self::FIRST, ['data' => ['pages' => 1, 'currencies' => []]]);
            $this->adminRequest($admin, 'POST', self::API, [], 502);
            $this->assertDatabaseCount('cpay_currencies', 4);
            DB::statement('ALTER TABLE provider_currency_routes ADD CONSTRAINT fixture_block CHECK (cpay_currency_id IS NOT NULL) NOT VALID');
            $this->respond(self::FIRST, ['data' => ['pages' => 1, 'currencies' => [['_id' => 'new', 'name' => 'TOKEN']]]]);
            $this->adminRequest($admin, 'POST', self::API, [], 500);
            $this->assertDatabaseCount('cpay_currencies', 4);
            $this->assertSame('eth', $eth->fresh()->cpay_currency_id);
        }
    }
}
