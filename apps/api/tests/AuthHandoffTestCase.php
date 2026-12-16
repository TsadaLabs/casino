<?php

namespace Tests;

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\Traits\ReadContracts;

abstract class AuthHandoffTestCase extends TestCase
{
    use ReadContracts;

    // Issuance and provider mocks stay in Laravel. Only the authenticated
    // read and its rejection after revocation use the selected read target.
    protected function assertPlayerHandoff(User $user, TestResponse $login): void
    {
        $headers = ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$login->json('data.token')];
        $this->app['auth']->forgetGuards();
        $this->contractRead('GET', '/api/player/wallets', server: $headers)
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $user->wallets()->sole()->id);

        $user->tokens()->delete();
        $this->app['auth']->forgetGuards();
        $this->contractRead('GET', '/api/player/wallets', server: $headers)->assertUnauthorized();
    }
}
