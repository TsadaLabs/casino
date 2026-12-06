<?php

namespace Database\Seeders;

use App\Models\Provider;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ProviderSeeder extends Seeder
{
    public function run(): void
    {
        $this->createProviderIfMissing([
            'name' => 'Slotegrator',
            'slug' => Str::slug('Slotegrator'),
            'type' => Provider::TYPE_GAME,
            'is_active' => true,
            'config' => [
                'slotegrator' => [
                    'base_url' => null,
                    'merchant_id' => null,
                    'merchant_key' => null,
                    'timeout' => null,
                    'verify_ssl' => null,
                ],
            ],
        ]);

        $this->createProviderIfMissing([
            'name' => 'GamingDBX',
            'slug' => 'gamingdbx',
            'type' => Provider::TYPE_CATALOG,
            'is_active' => false,
            'config' => [
                'gamingdbx' => [
                    'base_url' => 'https://api.gamingdbx.com/v1/catalog',
                    'timeout' => 15,
                    'verify_ssl' => true,
                ],
            ],
        ]);

        $this->createProviderIfMissing([
            'name' => 'Resend',
            'slug' => Str::slug('Resend'),
            'type' => Provider::TYPE_EMAIL,
            'is_active' => false,
            'config' => [
                'resend' => [
                    'api_key' => null,
                ],
            ],
        ]);

        $this->createProviderIfMissing([
            'name' => 'Dummy',
            'display_name' => 'Test payment',
            'deposit_description' => 'Test deposits without real funds.',
            'withdrawal_description' => 'Test withdrawals without real funds.',
            'display_icon' => 'test-payment',
            'sort_order' => 1000,
            'slug' => Str::slug('Dummy'),
            'type' => Provider::TYPE_PAYMENT,
            'is_active' => false,
            'config' => [
                'dummy' => [
                    'mode' => 'manual',
                    'auto_confirm_deposit' => true,
                    'auto_confirm_withdrawal' => true,
                ],
            ],
        ]);

        $this->createProviderIfMissing([
            'name' => 'CPAY',
            'display_name' => 'Cryptocurrency',
            'deposit_description' => 'Deposit using a supported cryptocurrency.',
            'withdrawal_description' => 'Withdraw funds to an external crypto wallet.',
            'display_icon' => 'crypto',
            'sort_order' => 10,
            'slug' => Str::slug('CPAY'),
            'type' => Provider::TYPE_PAYMENT,
            'is_active' => false,
            'config' => [
                'cpay' => [
                    'base_url' => null,
                    'public_key' => null,
                    'private_key' => null,
                    'callback_url' => null,
                    'timeout' => 10,
                    'verify_ssl' => true,
                ],
            ],
        ]);

        $this->createProviderIfMissing([
            'name' => 'Google Tag',
            'slug' => Str::slug('Google Tag'),
            'type' => Provider::TYPE_TRACKING,
            'is_active' => false,
            'config' => [
                'google_tag' => [
                    'tag_id' => null,
                ],
            ],
        ]);

        $this->createProviderIfMissing([
            'name' => 'Google OAuth',
            'slug' => Str::slug('Google OAuth'),
            'type' => Provider::TYPE_AUTH,
            'is_active' => false,
            'config' => [
                'oauth' => [
                    'provider' => 'google',
                    'client_id' => null,
                    'client_secret' => null,
                    'redirect_uri' => null,
                    'frontend_callback_url' => null,
                ],
            ],
        ]);

        $this->createProviderIfMissing([
            'name' => 'Facebook OAuth',
            'slug' => Str::slug('Facebook OAuth'),
            'type' => Provider::TYPE_AUTH,
            'is_active' => false,
            'config' => [
                'oauth' => [
                    'provider' => 'facebook',
                    'client_id' => null,
                    'client_secret' => null,
                    'redirect_uri' => null,
                    'frontend_callback_url' => null,
                ],
            ],
        ]);
    }

    private function createProviderIfMissing(array $attributes): void
    {
        if (Provider::query()->where('slug', $attributes['slug'])->exists()) {
            return;
        }

        Provider::query()->create($attributes);
    }
}
