<?php

namespace Tests\Contracts;

use App\Models\CpayCurrency;
use App\Models\Currency;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use App\Models\User;

class AdminCurrencyRouteWriteTest extends AdminReferenceWriteCase
{
    protected const RESOURCE = 'currency-routes';

    public function test_local_currency_mappings_preserve_the_provider_and_validate_cpay(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $player = User::factory()->create(['role' => 'player'])->createToken('fixture')->plainTextToken;
        $cpay = Provider::factory()->create(['name' => 'Cpay', 'slug' => 'cpay', 'type' => Provider::TYPE_PAYMENT]);
        $dummy = Provider::factory()->create(['name' => 'Fixture', 'slug' => 'fixture', 'type' => Provider::TYPE_PAYMENT]);
        $currency = Currency::factory()->create(['code' => 'USDT', 'name' => 'Fixture', 'sort_order' => 1]);
        foreach (['fixture-a', 'fixture-b'] as $code) {
            CpayCurrency::create(['cpay_currency_id' => $code, 'name' => 'USDT', 'title' => 'Fixture',
                'node_type' => 'test', 'currency_type' => 'token', 'last_synced_at' => now()]);
        }
        $input = ['currency_id' => $currency->id, 'provider_currency_code' => ' usdt ', 'network_code' => ' test ',
            'network_label' => ' Test ', 'direction' => 'both', 'meta' => ['sample' => 1]];
        $valid = ['provider_slug' => 'cpay', 'cpay_currency_id' => 'fixture-a'] + $input;
        $this->mutate(null, 'POST', null, $valid, 401);
        $this->mutate($player, 'POST', null, $valid, 403);
        $this->mutate($admin, 'POST', null, $input, 422);
        $this->mutate($admin, 'POST', null, ['provider_id' => $cpay->id] + $input, 422);
        foreach ([
            ['provider_id' => $dummy->id], ['provider_id' => 999999], ['provider_slug' => 'missing'],
            ['currency_id' => 999999], ['cpay_currency_id' => 'missing'], ['direction' => 'unknown'],
            ['is_active' => 'yes'], ['meta' => 'bad'], ['network_code' => str_repeat('a', 65)],
        ] as $invalid) {
            $this->mutate($admin, 'POST', null, $invalid + $valid, 422);
        }
        $created = $this->mutate($admin, 'POST', null, $valid, 201);
        $id = $created['id'];
        $this->assertSame('TEST', $created['network_code']);
        $this->assertArrayNotHasKey('config', $created['provider']);
        $this->mutate($player, 'DELETE', $id, [], 403);
        $this->mutate($admin, 'PUT', $id, ['cpay_currency_id' => 'missing'], 422);
        $edited = $this->mutate($admin, 'PUT', $id, ['provider_id' => $dummy->id, 'network_label' => null,
            'is_active' => false, 'cpay_currency_id' => null, 'meta' => null], 200);
        $this->assertSame($cpay->id, $edited['provider_id']);
        $this->assertSame('fixture-a', $edited['cpay_currency_id']);
        $this->mutate($admin, 'PUT', $id, ['direction' => 'deposit', 'cpay_currency_id' => 'fixture-b'], 200);
        $this->mutate($admin, 'DELETE', $id, [], 204);
        $this->mutate($admin, 'DELETE', $id, [], 404);
        $other = $this->mutate($admin, 'POST', null, ['provider_id' => $dummy->id, 'cpay_currency_id' => 'fixture-a'] + $input, 201);
        $this->assertNull($other['cpay_currency_id']);
        $this->assertSame(1, ProviderCurrencyRoute::count());
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('ledger_entries', 0);
    }
}
