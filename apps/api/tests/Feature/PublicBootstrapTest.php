<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class PublicBootstrapTest extends CatalogTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_bootstrap_returns_null_google_tag_when_provider_is_inactive(): void
    {
        Provider::query()->create([
            'name' => 'Google Tag',
            'slug' => 'google-tag',
            'type' => Provider::TYPE_TRACKING,
            'is_active' => false,
            'config' => [
                'google_tag' => [
                    'tag_id' => 'G-INACTIVE123',
                ],
            ],
        ]);

        $response = $this->getJson('/api/public/bootstrap');

        $response->assertOk();
        $response->assertHeader('Cache-Control', 'max-age=60, public');
        $response->assertJsonPath('data.tracking.google_tag_id', null);
    }

    public function test_bootstrap_returns_active_google_tag_and_caches_it_for_one_minute(): void
    {
        $provider = Provider::query()->create([
            'name' => 'Google Tag',
            'slug' => 'google-tag',
            'type' => Provider::TYPE_TRACKING,
            'is_active' => true,
            'config' => [
                'google_tag' => [
                    'tag_id' => 'G-OLD123456',
                ],
            ],
        ]);

        $this->getJson('/api/public/bootstrap')
            ->assertOk()
            ->assertJsonPath('data.tracking.google_tag_id', 'G-OLD123456');

        $provider->update([
            'config' => [
                'google_tag' => [
                    'tag_id' => 'G-NEW123456',
                ],
            ],
        ]);

        $this->getJson('/api/public/bootstrap')
            ->assertOk()
            ->assertJsonPath('data.tracking.google_tag_id', 'G-OLD123456');
    }

    public function test_bootstrap_returns_active_payment_provider_catalog_without_private_config(): void
    {
        $usdt = Currency::factory()->create([
            'code' => 'USDT',
            'name' => 'Tether',
            'precision' => 6,
            'is_default' => true,
            'sort_order' => 20,
        ]);
        $btc = Currency::factory()->create([
            'code' => 'BTC',
            'name' => 'Bitcoin',
            'precision' => 8,
            'sort_order' => 10,
        ]);
        $disabledCurrency = Currency::factory()->create([
            'code' => 'OFF',
            'is_enabled' => false,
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
            'config' => [
                'cpay' => [
                    'private_key' => 'must-not-be-public',
                ],
            ],
        ]);
        $inactiveProvider = Provider::query()->create([
            'name' => 'Inactive payments',
            'slug' => 'inactive-payments',
            'type' => Provider::TYPE_PAYMENT,
            'is_active' => false,
        ]);

        $this->createPaymentRoute($cpay, $usdt, 'TRON', ProviderCurrencyRoute::DIRECTION_DEPOSIT);
        $this->createPaymentRoute($cpay, $usdt, 'BSC', ProviderCurrencyRoute::DIRECTION_BOTH);
        $this->createPaymentRoute($cpay, $btc, 'BTC', ProviderCurrencyRoute::DIRECTION_WITHDRAW);
        $this->createPaymentRoute($cpay, $disabledCurrency, 'OFF', ProviderCurrencyRoute::DIRECTION_BOTH);
        $this->createPaymentRoute($cpay, $btc, 'INACTIVE', ProviderCurrencyRoute::DIRECTION_BOTH, false);
        $this->createPaymentRoute($inactiveProvider, $usdt, 'INACTIVE_PROVIDER', ProviderCurrencyRoute::DIRECTION_BOTH);

        $response = $this->getJson('/api/public/bootstrap');

        $response
            ->assertOk()
            ->assertJsonCount(1, 'data.payments.providers')
            ->assertJsonPath('data.payments.providers.0.display_name', 'Cryptocurrency')
            ->assertJsonPath('data.payments.providers.0.deposit_description', 'Deposit using a supported cryptocurrency.')
            ->assertJsonPath('data.payments.providers.0.withdrawal_description', 'Withdraw funds to an external crypto wallet.')
            ->assertJsonPath('data.payments.providers.0.display_icon', 'crypto')
            ->assertJsonPath('data.payments.providers.0.sort_order', 10)
            ->assertJsonPath('data.payments.providers.0.flow', 'crypto-wallet')
            ->assertJsonCount(2, 'data.payments.providers.0.currencies')
            ->assertJsonPath('data.payments.providers.0.currencies.0.code', 'USDT')
            ->assertJsonPath('data.payments.providers.0.currencies.0.precision', 6)
            ->assertJsonCount(2, 'data.payments.providers.0.currencies.0.routes')
            ->assertJsonPath('data.payments.providers.0.currencies.0.routes.0.network_code', 'BSC')
            ->assertJsonPath('data.payments.providers.0.currencies.0.routes.1.network_code', 'TRON')
            ->assertJsonPath('data.payments.providers.0.currencies.1.code', 'BTC')
            ->assertJsonPath('data.payments.providers.0.currencies.1.routes.0.direction', ProviderCurrencyRoute::DIRECTION_WITHDRAW)
            ->assertJsonMissingPath('data.payments.providers.0.name')
            ->assertJsonMissingPath('data.payments.providers.0.slug')
            ->assertJsonMissingPath('data.payments.providers.0.config');
    }

    private function createPaymentRoute(
        Provider $provider,
        Currency $currency,
        string $networkCode,
        string $direction,
        bool $isActive = true,
    ): ProviderCurrencyRoute {
        return ProviderCurrencyRoute::query()->create([
            'provider_id' => $provider->id,
            'currency_id' => $currency->id,
            'provider_currency_code' => $currency->code,
            'network_code' => $networkCode,
            'network_label' => $networkCode,
            'direction' => $direction,
            'is_active' => $isActive,
        ]);
    }
}
