<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletAddress;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class PlayerWalletAddressTest extends TestCase
{
    use RefreshAllDatabases;

    public function test_player_can_create_and_reuse_cpay_deposit_address(): void
    {
        Http::preventStrayRequests();

        $user = User::factory()->create(['role' => 'player']);
        Sanctum::actingAs($user);

        $currency = Currency::factory()->create([
            'code' => 'USDT',
            'name' => 'Tether (USDT)',
        ]);

        $wallet = Wallet::factory()->create([
            'user_id' => $user->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
        ]);

        $provider = Provider::query()->create([
            'name' => 'CPAY',
            'slug' => 'cpay',
            'type' => Provider::TYPE_PAYMENT,
            'is_active' => true,
            'config' => [
                'cpay' => [
                    'base_url' => 'https://api.cpay.world',
                    'public_key' => 'public-key',
                    'private_key' => 'private-key',
                    'callback_url' => null,
                    'timeout' => 10,
                    'verify_ssl' => true,
                ],
            ],
        ]);

        $route = ProviderCurrencyRoute::query()->create([
            'provider_id' => $provider->id,
            'currency_id' => $currency->id,
            'provider_currency_code' => 'USDT',
            'network_code' => 'TRON',
            'network_label' => 'Tron (TRC20)',
            'direction' => ProviderCurrencyRoute::DIRECTION_DEPOSIT,
            'is_active' => true,
            'meta' => [
                'provider' => 'cpay',
                'cpay_node_type' => 'tron',
            ],
        ]);

        Http::fake([
            'https://api.cpay.world/api/public/auth' => Http::response([
                'token' => 'cpay-token',
            ], 200),
            'https://api.cpay.world/api/public/currency*' => Http::response([
                'data' => [
                    'currencies' => [
                        [
                            '_id' => 'cpay-usdt-tron-id',
                            'name' => 'USDT',
                            'title' => 'Tether USD',
                            'nodeType' => 'tron',
                        ],
                    ],
                    'pages' => 1,
                ],
            ], 200),
            'https://api.cpay.world/api/public/wallet/cpay-usdt-tron-id' => Http::response([
                'data' => [
                    'id' => 'wallet-123',
                    'address' => 'TTEST123ADDRESS',
                    'passphrase' => 'secret-passphrase',
                ],
            ], 200),
        ]);

        $firstResponse = $this->postJson('/api/player/wallets/'.$wallet->id.'/deposit-address', [
            'provider_currency_route_id' => $route->id,
        ]);

        $firstResponse->assertOk();
        $firstResponse->assertJsonPath('data.address', 'TTEST123ADDRESS');
        $firstResponse->assertJsonPath('data.provider_currency_route.network_code', 'TRON');
        $firstResponse->assertJsonMissingPath('data.provider');
        $firstResponse->assertJsonMissingPath('data.provider_id');
        $firstResponse->assertJsonMissingPath('data.reference');

        $this->assertDatabaseHas('wallet_addresses', [
            'wallet_id' => $wallet->id,
            'provider_id' => $provider->id,
            'provider_currency_route_id' => $route->id,
            'address' => 'TTEST123ADDRESS',
            'reference' => 'wallet-123',
        ]);

        $createdAddressId = WalletAddress::query()->value('id');

        $secondResponse = $this->postJson('/api/player/wallets/'.$wallet->id.'/deposit-address', [
            'provider_currency_route_id' => $route->id,
        ]);

        $secondResponse->assertOk();
        $secondResponse->assertJsonPath('data.id', $createdAddressId);
        Http::assertSentCount(3);
    }
}
