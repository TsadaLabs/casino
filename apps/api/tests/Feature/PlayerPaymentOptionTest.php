<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use App\Models\User;
use App\Models\Wallet;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class PlayerPaymentOptionTest extends CatalogTestCase
{
    public function test_player_can_list_payment_options_for_wallet_currency(): void
    {
        $user = User::factory()->create(['role' => 'player']);
        $this->withToken($user->createToken('contract')->plainTextToken);

        $usdt = Currency::factory()->create(['code' => 'USDT', 'name' => 'Tether']);
        $btc = Currency::factory()->create(['code' => 'BTC', 'name' => 'Bitcoin']);

        $wallet = Wallet::factory()->create([
            'user_id' => $user->id,
            'currency_id' => $usdt->id,
            'type' => Wallet::TYPE_FUNDS,
        ]);

        $dummy = Provider::query()->create([
            'name' => 'Dummy',
            'display_name' => 'Test payment',
            'deposit_description' => 'Test deposits without real funds.',
            'withdrawal_description' => 'Test withdrawals without real funds.',
            'display_icon' => 'test-payment',
            'sort_order' => 1000,
            'slug' => 'dummy',
            'type' => Provider::TYPE_PAYMENT,
            'is_active' => true,
            'config' => ['dummy' => ['mode' => 'manual']],
        ]);

        $cpay = Provider::query()->create([
            'name' => 'CPAY',
            'display_name' => 'Cryptocurrency',
            'deposit_description' => 'Deposit using a supported cryptocurrency.',
            'withdrawal_description' => 'Withdraw funds to an external crypto wallet.',
            'display_icon' => 'crypto',
            'sort_order' => 10,
            'slug' => 'cpay',
            'type' => Provider::TYPE_PAYMENT,
            'is_active' => true,
            'config' => ['cpay' => []],
        ]);

        ProviderCurrencyRoute::query()->create([
            'provider_id' => $dummy->id,
            'currency_id' => $usdt->id,
            'provider_currency_code' => 'USDT',
            'network_code' => 'INTERNAL',
            'network_label' => 'Test route',
            'direction' => ProviderCurrencyRoute::DIRECTION_BOTH,
            'is_active' => true,
        ]);

        ProviderCurrencyRoute::query()->create([
            'provider_id' => $cpay->id,
            'currency_id' => $usdt->id,
            'provider_currency_code' => 'USDT',
            'network_code' => 'TRON',
            'network_label' => 'Tron (TRC20)',
            'direction' => ProviderCurrencyRoute::DIRECTION_DEPOSIT,
            'is_active' => true,
        ]);

        ProviderCurrencyRoute::query()->create([
            'provider_id' => $cpay->id,
            'currency_id' => $btc->id,
            'provider_currency_code' => 'BTC',
            'network_code' => 'BTC',
            'network_label' => 'Bitcoin',
            'direction' => ProviderCurrencyRoute::DIRECTION_BOTH,
            'is_active' => true,
        ]);

        $this->getJson('/api/player/wallets/'.$wallet->id.'/payment-options?direction=deposit')
            ->assertOk()
            ->assertJsonPath('data.wallet.currency.code', 'USDT')
            ->assertJsonCount(2, 'data.providers')
            ->assertJsonPath('data.providers.0.display_name', 'Cryptocurrency')
            ->assertJsonPath('data.providers.0.description', 'Deposit using a supported cryptocurrency.')
            ->assertJsonPath('data.providers.0.flow', 'crypto-wallet')
            ->assertJsonPath('data.providers.0.routes.0.network_code', 'TRON')
            ->assertJsonPath('data.providers.1.display_name', 'Test payment')
            ->assertJsonPath('data.providers.1.routes.0.network_code', 'INTERNAL')
            ->assertJsonMissingPath('data.providers.0.name')
            ->assertJsonMissingPath('data.providers.0.slug');

        $base = '/api/player/wallets/'.$wallet->id.'/payment-options';
        $this->getJson($base.'?direction=withdrawal')->assertOk()->assertJsonCount(1, 'data.providers')
            ->assertJsonPath('data.providers.0.flow', 'test-payment')->assertJsonMissingPath('data.providers.0.config');
        $this->getJson($base)->assertUnprocessable();
        $this->getJson($base.'?direction=other')->assertUnprocessable();
        $bonus = Wallet::factory()->create(['user_id' => $user->id, 'currency_id' => $usdt->id, 'type' => Wallet::TYPE_BONUS]);
        $this->getJson('/api/player/wallets/'.$bonus->id.'/payment-options?direction=deposit')->assertNotFound();
        $other = Wallet::factory()->create();
        $this->getJson('/api/player/wallets/'.$other->id.'/payment-options?direction=deposit')->assertForbidden();
    }
}
