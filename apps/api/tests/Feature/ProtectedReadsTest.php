<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\Currency;
use App\Models\User;
use App\Models\Wallet;
use App\Services\LedgerService;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class ProtectedReadsTest extends CatalogTestCase
{
    private function asUser(User $user): void
    {
        $this->app['auth']->forgetGuards();
        $this->withToken($user->createToken('contract')->plainTextToken);
    }

    public function test_bearer_authentication_rejects_missing_expired_and_revoked_tokens(): void
    {
        $path = '/api/player/currencies';
        $this->getJson($path)->assertUnauthorized();
        $player = User::factory()->create(['role' => 'player']);
        $expired = $player->createToken('expired', ['*'], now()->subMinute());
        $this->withToken($expired->plainTextToken)->getJson($path)->assertUnauthorized();

        $this->asUser($player);
        Currency::factory()->create(['is_enabled' => false]);
        Currency::factory()->create(['code' => 'USD', 'is_enabled' => true]);
        $this->getJson($path)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'USD');
        $player->tokens()->delete();
        $this->app['auth']->forgetGuards();
        $this->getJson($path)->assertUnauthorized();
    }

    public function test_geo_restriction_still_applies_with_a_valid_token(): void
    {
        $this->asUser(User::factory()->create(['role' => 'player']));
        Country::create(['code' => 'CY', 'name' => 'Cyprus', 'is_restricted' => true]);
        $this->withHeader('CF-IPCountry', 'CY')->getJson('/api/player/wallets')
            ->assertStatus(451)->assertJsonPath('error_code', 'country_blocked');
    }

    public function test_admin_me_requires_an_admin_with_verified_email(): void
    {
        $this->getJson('/api/admin/me')->assertUnauthorized();
        $this->asUser(User::factory()->create(['role' => 'player']));
        $this->getJson('/api/admin/me')->assertForbidden();
        $this->asUser(User::factory()->create(['role' => 'admin', 'email_verified_at' => null]));
        $this->getJson('/api/admin/me')->assertForbidden();
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->asUser($admin);
        $this->getJson('/api/admin/me')->assertOk()->assertJsonPath('data.user.id', $admin->id)
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_balance_and_statement_are_limited_to_the_owner_and_keep_minor_units(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $funds = Wallet::factory()->create(['user_id' => $player->id]);
        Wallet::factory()->create(['user_id' => $player->id, 'type' => Wallet::TYPE_BONUS, 'currency_id' => $funds->currency_id]);
        $other = Wallet::factory()->create();
        $player->update(['selected_wallet_id' => $funds->id]);
        foreach ([500, 301] as $amount) {
            app(LedgerService::class)->deposit($player->id, $funds->currency_id, Wallet::TYPE_FUNDS, $amount, 'fixture-'.$amount);
        }
        $this->asUser($player);
        $prefix = '/api/player/wallets';
        $this->getJson($prefix)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.is_selected', true)->assertJsonPath('data.1.balance_minor', 0);
        foreach (['balance', 'statement'] as $suffix) {
            $this->getJson("$prefix/{$other->id}/$suffix")->assertNotFound()->assertJsonPath('code', 'WALLET_NOT_FOUND');
        }
        $this->getJson("$prefix/{$funds->id}/balance")->assertOk()->assertJsonPath('data.balance_minor', 801);
        $path = "$prefix/{$funds->id}/statement";
        $page = $this->getJson($path.'?limit=1')->assertOk()->assertJsonPath('data.0.amount_minor', 301);
        $this->getJson($path.'?cursor='.$page->json('meta.next_cursor'))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.amount_minor', 500);
        $this->getJson($path.'?from=2099-01-01')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($path.'?limit=101')->assertUnprocessable();
        $this->getJson($path.'?from=2025-01-01&to=2024-01-01')->assertUnprocessable();
    }
}
