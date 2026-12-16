<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\Currency;
use App\Models\Provider;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Group;
use Tests\AuthHandoffTestCase;

class PlayerOAuthTest extends AuthHandoffTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'http://api.test',
            'app.frontend_app_url' => 'http://app.test',
        ]);
    }

    public function test_google_redirect_returns_provider_authorization_url(): void
    {
        $this->createOAuthProvider('google');

        $response = $this->withHeader('CF-IPCountry', 'CY')
            ->getJson('/api/player/oauth/google/redirect?intent=login');

        $response->assertRedirect();

        $location = $response->headers->get('Location');

        $this->assertIsString($location);
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertSame('google-client-id', $query['client_id'] ?? null);
        $this->assertSame('http://api.test/api/player/oauth/google/callback', $query['redirect_uri'] ?? null);
        $this->assertSame('code', $query['response_type'] ?? null);
        $this->assertSame('openid email profile', $query['scope'] ?? null);
        $this->assertNotEmpty($query['state'] ?? null);
    }

    public function test_oauth_urls_are_always_resolved_from_application_config(): void
    {
        config([
            'app.url' => 'https://api.example.test',
            'app.frontend_app_url' => 'https://app.example.test',
        ]);

        $this->createOAuthProvider('google', [
            'redirect_uri' => 'https://manual-api.example.test/ignored',
            'frontend_callback_url' => 'https://manual-app.example.test/ignored',
        ]);

        $response = $this->getJson('/api/player/oauth/google/redirect?intent=login');

        $response->assertRedirect();

        $location = $response->headers->get('Location');
        $this->assertIsString($location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('https://api.example.test/api/player/oauth/google/callback', $query['redirect_uri'] ?? null);

        $callbackUrl = app(\App\Services\PlayerOAuthService::class)->frontendCallbackUrl([
            'provider' => 'google',
            'code' => 'exchange-code',
        ]);

        $this->assertSame('https://app.example.test/auth/oauth/callback?provider=google&code=exchange-code', $callbackUrl);
    }

    #[Group('catalog-contract')]
    public function test_google_callback_creates_player_social_account_wallets_and_exchange_token(): void
    {
        $this->createOAuthProvider('google');
        Currency::factory()->create(['is_enabled' => true, 'is_default' => true]);
        Country::query()->create([
            'code' => 'CY',
            'name' => 'Cyprus',
        ]);

        $state = $this->startOAuthAndReturnState('google', ['CF-IPCountry' => 'CY'], 'register', true);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'google-access-token',
            ]),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'google-user-123',
                'email' => 'Player@Example.test',
                'picture' => 'https://example.test/avatar.png',
            ]),
        ]);

        $callback = $this->getJson("/api/player/oauth/google/callback?code=provider-code&state={$state}");

        $callback->assertRedirect();

        $query = $this->redirectQuery($callback->headers->get('Location'));
        $this->assertArrayHasKey('code', $query);
        $this->assertSame('google', $query['provider'] ?? null);
        $this->assertSame('register', $query['intent'] ?? null);

        $exchange = $this->postJson('/api/player/oauth/exchange', [
            'code' => $query['code'],
            'device_name' => 'test-browser',
        ]);

        $exchange->assertOk();
        $exchange->assertJsonStructure([
            'data' => [
                'token',
                'user' => [
                    'id',
                    'email',
                    'username',
                    'email_verified_at',
                    'role',
                    'selected_wallet_id',
                    'wallets',
                ],
            ],
        ]);
        $exchange->assertJsonPath('data.user.email', 'player@example.test');
        $exchange->assertJsonPath('data.user.role', 'player');
        $this->assertMatchesRegularExpression('/^[A-Z][a-z]+[A-Z][a-z]+[0-9]{4,6}$/', $exchange->json('data.user.username'));

        $user = User::query()->where('email', 'player@example.test')->firstOrFail();

        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertNull($user->password);
        $this->assertSame($exchange->json('data.user.username'), $user->username);
        $this->assertNotNull($user->selected_wallet_id);
        $this->assertSame('CY', $user->country?->code);

        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $user->id,
            'provider' => 'google',
            'provider_user_id' => 'google-user-123',
            'email' => 'player@example.test',
        ]);
        $this->assertDatabaseCount('wallets', 1);

        $this->assertPlayerHandoff($user, $exchange);
    }

    public function test_callback_reuses_existing_linked_social_account(): void
    {
        $this->createOAuthProvider('facebook');

        $user = User::factory()->create([
            'role' => 'player',
            'email' => 'linked@example.test',
        ]);

        SocialAccount::query()->create([
            'user_id' => $user->id,
            'provider' => 'facebook',
            'provider_user_id' => 'facebook-user-123',
            'email' => 'old@example.test',
        ]);

        $state = $this->startOAuthAndReturnState('facebook');

        Http::fake([
            'https://graph.facebook.com/v20.0/oauth/access_token' => Http::response([
                'access_token' => 'facebook-access-token',
            ]),
            'https://graph.facebook.com/v20.0/me*' => Http::response([
                'id' => 'facebook-user-123',
                'email' => 'linked@example.test',
                'picture' => ['data' => ['url' => 'https://example.test/fb.png']],
            ]),
        ]);

        $callback = $this->getJson("/api/player/oauth/facebook/callback?code=provider-code&state={$state}");
        $callback->assertRedirect();

        $query = $this->redirectQuery($callback->headers->get('Location'));

        $exchange = $this->postJson('/api/player/oauth/exchange', [
            'code' => $query['code'],
        ]);

        $exchange->assertOk();
        $exchange->assertJsonPath('data.user.id', $user->id);

        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $user->id,
            'provider' => 'facebook',
            'provider_user_id' => 'facebook-user-123',
            'email' => 'linked@example.test',
            'avatar_url' => 'https://example.test/fb.png',
        ]);
    }

    public function test_callback_rejects_existing_email_without_linked_social_account(): void
    {
        $this->createOAuthProvider('google');

        User::factory()->create([
            'role' => 'player',
            'email' => 'existing@example.test',
        ]);

        $state = $this->startOAuthAndReturnState('google', [], 'register', true);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'google-access-token',
            ]),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'new-google-user',
                'email' => 'existing@example.test',
            ]),
        ]);

        $callback = $this->getJson("/api/player/oauth/google/callback?code=provider-code&state={$state}");
        $callback->assertRedirect();

        $query = $this->redirectQuery($callback->headers->get('Location'));

        $this->assertSame('oauth_failed', $query['error'] ?? null);
        $this->assertStringContainsString('already exists', $query['message'] ?? '');
        $this->assertDatabaseCount('social_accounts', 0);
    }

    public function test_exchange_code_can_only_be_used_once(): void
    {
        $this->createOAuthProvider('google');

        $state = $this->startOAuthAndReturnState('google', [], 'register', true);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'google-access-token',
            ]),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'single-use-google-user',
                'email' => 'single-use@example.test',
            ]),
        ]);

        $callback = $this->getJson("/api/player/oauth/google/callback?code=provider-code&state={$state}");
        $query = $this->redirectQuery($callback->headers->get('Location'));

        $this->postJson('/api/player/oauth/exchange', [
            'code' => $query['code'],
        ])->assertOk();

        $this->postJson('/api/player/oauth/exchange', [
            'code' => $query['code'],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['code']);
    }

    public function test_oauth_login_does_not_create_an_unknown_account(): void
    {
        $this->createOAuthProvider('google');
        $state = $this->startOAuthAndReturnState('google', [], 'login');

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'google-access-token',
            ]),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'unknown-google-user',
                'email' => 'unknown@example.test',
            ]),
        ]);

        $callback = $this->getJson("/api/player/oauth/google/callback?code=provider-code&state={$state}");
        $callback->assertRedirect();

        $query = $this->redirectQuery($callback->headers->get('Location'));
        $this->assertSame('oauth_failed', $query['error'] ?? null);
        $this->assertSame('login', $query['intent'] ?? null);
        $this->assertStringContainsString('No account was found', $query['message'] ?? '');
        $this->assertDatabaseMissing('users', ['email' => 'unknown@example.test']);
    }

    public function test_oauth_state_expires_and_cannot_be_used_with_another_provider(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $this->createOAuthProvider('google');
        $this->createOAuthProvider('facebook');
        $state = $this->startOAuthAndReturnState('google');
        $this->assertCallbackFailure('facebook', $state, 'OAuth state is invalid or expired.');
        $this->assertCallbackFailure('google', $state, 'OAuth state is invalid or expired.');
        $state = $this->startOAuthAndReturnState('facebook');
        $this->travel(601)->seconds();
        $this->assertCallbackFailure('facebook', $state, 'OAuth state is invalid or expired.');
        Http::assertNothingSent();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_missing_provider_code_consumes_state_before_any_request(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $this->createOAuthProvider('google');
        $state = $this->startOAuthAndReturnState('google');
        $this->assertCallbackFailure('google', $state, 'OAuth authorization code is missing.', '');
        $this->assertCallbackFailure('google', $state, 'OAuth state is invalid or expired.');
        Http::assertNothingSent();
        $this->assertDatabaseCount('social_accounts', 0);
    }

    public function test_failed_provider_exchange_and_missing_profile_fields_do_not_register_players(): void
    {
        Http::preventStrayRequests();
        $this->createOAuthProvider('google');
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::sequence()
                ->pushStatus(503)
                ->push([])
                ->push(['access_token' => 'fake'])
                ->push(['access_token' => 'fake']),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::sequence()
                ->push(['email' => 'fixture@example.test'])
                ->push(['sub' => 'fixture']),
        ]);
        foreach ([
            'OAuth token exchange failed.',
            'OAuth provider did not return an access token.',
            'OAuth provider did not return an account identifier.',
            'Your social account did not provide an email address.',
        ] as $message) {
            $state = $this->startOAuthAndReturnState('google', [], 'register', true);
            $this->assertCallbackFailure('google', $state, $message);
            $this->assertCallbackFailure('google', $state, 'OAuth state is invalid or expired.');
        }
        Http::assertSentCount(6);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('social_accounts', 0);
        $this->assertDatabaseCount('wallets', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_facebook_callback_cannot_be_replayed_and_exchange_expires(): void
    {
        $code = $this->facebookExchangeCode();
        $this->travel(301)->seconds();
        $this->postJson('/api/player/oauth/exchange', ['code' => $code])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertDatabaseCount('social_accounts', 1);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_exchange_checks_current_role_and_consumes_the_code_on_denial(): void
    {
        $code = $this->facebookExchangeCode();
        $user = User::sole();
        foreach (['admin', 'player'] as $role) {
            $user->forceFill(['role' => $role])->save();
            $this->postJson('/api/player/oauth/exchange', ['code' => $code])
                ->assertUnprocessable()->assertJsonValidationErrors('code');
        }
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    private function facebookExchangeCode(): string
    {
        Http::preventStrayRequests();
        $this->createOAuthProvider('facebook');
        $state = $this->startOAuthAndReturnState('facebook', [], 'register', true);
        Http::fake([
            'https://graph.facebook.com/v20.0/oauth/access_token' => Http::response(['access_token' => 'fake']),
            'https://graph.facebook.com/v20.0/me*' => Http::response([
                'id' => 'fixture',
                'email' => 'FB@Example.test',
                'picture' => ['data' => ['url' => 'https://example.test/fixture.png']],
            ]),
        ]);
        $response = $this->getJson("/api/player/oauth/facebook/callback?state={$state}&code=fixture");
        $response->assertRedirect();
        $query = $this->redirectQuery($response->headers->get('Location'));
        $this->assertSame('register', $query['intent']);
        $this->assertTrue(isset($query['code']) && ! isset($query['token']));
        $this->assertDatabaseHas('social_accounts', ['provider' => 'facebook', 'provider_user_id' => 'fixture',
            'avatar_url' => 'https://example.test/fixture.png', 'email' => 'fb@example.test']);
        $this->assertCallbackFailure('facebook', $state, 'OAuth state is invalid or expired.');
        Http::assertSentCount(2);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        return $query['code'];
    }

    private function assertCallbackFailure(string $provider, string $state, string $message, string $code = 'fixture'): void
    {
        $response = $this->getJson("/api/player/oauth/{$provider}/callback?state={$state}&code={$code}");
        $response->assertRedirect();
        $query = $this->redirectQuery($response->headers->get('Location'));
        $this->assertSame('oauth_failed', $query['error'] ?? null);
        $this->assertSame($message, $query['message'] ?? null);
        $this->assertFalse(isset($query['code']) || isset($query['token']));
    }

    public function test_oauth_registration_requires_terms_acceptance(): void
    {
        $this->createOAuthProvider('google');

        $this->getJson('/api/player/oauth/google/redirect?intent=register')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('terms_accepted');
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function startOAuthAndReturnState(
        string $provider,
        array $headers = [],
        string $intent = 'login',
        bool $termsAccepted = false,
    ): string {
        $queryString = http_build_query(array_filter([
            'intent' => $intent,
            'terms_accepted' => $intent === 'register' ? ($termsAccepted ? '1' : '0') : null,
        ], static fn (mixed $value): bool => $value !== null));

        $response = $this->withHeaders($headers)
            ->getJson("/api/player/oauth/{$provider}/redirect?{$queryString}");

        $response->assertRedirect();

        $query = $this->redirectQuery($response->headers->get('Location'));

        $this->assertNotEmpty($query['state'] ?? null);

        return (string) $query['state'];
    }

    private function createOAuthProvider(string $provider, array $oauthOverrides = []): Provider
    {
        return Provider::query()->create([
            'name' => $provider === 'google' ? 'Google OAuth' : 'Facebook OAuth',
            'slug' => "{$provider}-oauth",
            'type' => Provider::TYPE_AUTH,
            'is_active' => true,
            'config' => [
                'oauth' => array_merge([
                    'provider' => $provider,
                    'client_id' => "{$provider}-client-id",
                    'client_secret' => "{$provider}-client-secret",
                ], $oauthOverrides),
            ],
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function redirectQuery(?string $location): array
    {
        $this->assertIsString($location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return array_map(static fn (mixed $value): string => (string) $value, $query);
    }
}
