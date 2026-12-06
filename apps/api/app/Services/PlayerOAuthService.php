<?php

namespace App\Services;

use App\Models\Provider;
use App\Models\SocialAccount;
use App\Models\User;
use App\Support\Events\EventRecorder;
use App\Support\Events\EventType;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PlayerOAuthService
{
    public const PROVIDER_GOOGLE = 'google';

    public const PROVIDER_FACEBOOK = 'facebook';

    private const STATE_TTL_SECONDS = 600;

    private const EXCHANGE_TTL_SECONDS = 300;

    /**
     * @var array<string, array<string, mixed>|null>
     */
    private array $providerConfigs = [];

    public function __construct(
        private readonly CountryResolutionService $countryResolutionService,
        private readonly WalletProvisioningService $walletProvisioningService,
        private readonly EventRecorder $eventRecorder,
        private readonly PlayerUsernameGenerator $usernameGenerator,
    ) {}

    /**
     * @return list<string>
     */
    public function supportedProviders(): array
    {
        return [
            self::PROVIDER_GOOGLE,
            self::PROVIDER_FACEBOOK,
        ];
    }

    public function authorizationUrl(
        string $provider,
        Request $request,
        string $intent,
        bool $termsAccepted,
    ): string {
        $this->ensureSupportedProvider($provider);
        $this->ensureConfigured($provider);

        $state = Str::random(48);

        Cache::put($this->stateCacheKey($state), [
            'provider' => $provider,
            'intent' => $intent,
            'terms_accepted_at' => $intent === 'register' && $termsAccepted
                ? Carbon::now()->toISOString()
                : null,
            'country_id' => $this->countryResolutionService->resolveCountryId($request),
            'created_at' => Carbon::now()->toISOString(),
        ], self::STATE_TTL_SECONDS);

        $params = [
            'client_id' => $this->clientId($provider),
            'redirect_uri' => $this->redirectUri($provider),
            'response_type' => 'code',
            'scope' => $this->scope($provider),
            'state' => $state,
        ];

        if ($provider === self::PROVIDER_GOOGLE) {
            $params['access_type'] = 'online';
            $params['prompt'] = 'select_account';
        }

        return $this->authorizationEndpoint($provider).'?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @return array{code:string,user:User,account:SocialAccount,created:bool,intent:string}
     */
    public function handleCallback(string $provider, Request $request): array
    {
        $this->ensureSupportedProvider($provider);
        $this->ensureConfigured($provider);

        if ($request->filled('error')) {
            throw ValidationException::withMessages([
                'provider' => [(string) $request->query('error_description', $request->query('error'))],
            ]);
        }

        $state = (string) $request->query('state', '');
        $statePayload = is_string($state) && $state !== ''
            ? Cache::pull($this->stateCacheKey($state))
            : null;

        if (! is_array($statePayload) || ($statePayload['provider'] ?? null) !== $provider) {
            throw ValidationException::withMessages([
                'state' => ['OAuth state is invalid or expired.'],
            ]);
        }

        $intent = (string) ($statePayload['intent'] ?? '');

        if (! in_array($intent, ['login', 'register'], true)) {
            throw ValidationException::withMessages([
                'state' => ['OAuth state is invalid or expired.'],
            ]);
        }

        $request->attributes->set('oauth_intent', $intent);

        $code = (string) $request->query('code', '');

        if ($code === '') {
            throw ValidationException::withMessages([
                'code' => ['OAuth authorization code is missing.'],
            ]);
        }

        $profile = $this->fetchProfile($provider, $code);
        $providerUserId = $this->normalizeProviderUserId($profile['id'] ?? null);
        $email = $this->normalizeEmail($profile['email'] ?? null);

        if ($providerUserId === null) {
            throw ValidationException::withMessages([
                'provider' => ['OAuth provider did not return an account identifier.'],
            ]);
        }

        if ($email === null) {
            throw ValidationException::withMessages([
                'email' => ['Your social account did not provide an email address.'],
            ]);
        }

        $result = DB::transaction(function () use ($provider, $profile, $providerUserId, $email, $statePayload, $intent): array {
            $socialAccount = SocialAccount::query()
                ->where('provider', $provider)
                ->where('provider_user_id', $providerUserId)
                ->lockForUpdate()
                ->first();

            if ($socialAccount) {
                $socialAccount->update([
                    'email' => $email,
                    'avatar_url' => $profile['avatar_url'] ?? null,
                ]);

                $user = $socialAccount->user;

                if (! $user || $user->role !== 'player') {
                    throw ValidationException::withMessages([
                        'provider' => ['This social account is not linked to a player account.'],
                    ]);
                }

                if ($intent === 'register' && ! $user->terms_accepted_at && $statePayload['terms_accepted_at']) {
                    $user->forceFill(['terms_accepted_at' => $statePayload['terms_accepted_at']])->save();
                }

                return [
                    'user' => $user,
                    'account' => $socialAccount,
                    'created' => false,
                ];
            }

            $existingUser = User::query()
                ->where('email', $email)
                ->lockForUpdate()
                ->first();

            if ($existingUser) {
                throw ValidationException::withMessages([
                    'email' => ['An account with this email already exists. Please log in with email and link this provider from your account settings.'],
                ]);
            }

            if ($intent === 'login') {
                throw ValidationException::withMessages([
                    'email' => ['No account was found. Register to create one.'],
                ]);
            }

            $user = User::query()->create([
                'email' => $email,
                'username' => $this->usernameGenerator->generate(),
                'password' => null,
                'role' => 'player',
                'country_id' => $statePayload['country_id'] ?? null,
                'terms_accepted_at' => $statePayload['terms_accepted_at'] ?? null,
            ]);

            $user->forceFill([
                'email_verified_at' => Carbon::now(),
            ])->save();

            $this->walletProvisioningService->provisionForUser($user);
            $user->refresh();

            $socialAccount = SocialAccount::query()->create([
                'user_id' => $user->id,
                'provider' => $provider,
                'provider_user_id' => $providerUserId,
                'email' => $email,
                'avatar_url' => $profile['avatar_url'] ?? null,
            ]);

            return [
                'user' => $user,
                'account' => $socialAccount,
                'created' => true,
            ];
        });

        $this->recordAuthEvent($provider, $result['user'], $result['created'], $intent);

        $exchangeCode = Str::random(64);

        Cache::put($this->exchangeCacheKey($exchangeCode), [
            'user_id' => $result['user']->id,
            'provider' => $provider,
            'created' => $result['created'],
            'intent' => $intent,
        ], self::EXCHANGE_TTL_SECONDS);

        return [
            'code' => $exchangeCode,
            'user' => $result['user'],
            'account' => $result['account'],
            'created' => $result['created'],
            'intent' => $intent,
        ];
    }

    public function consumeExchangeCode(string $code): User
    {
        $payload = Cache::pull($this->exchangeCacheKey($code));

        if (! is_array($payload) || ! isset($payload['user_id'])) {
            throw ValidationException::withMessages([
                'code' => ['OAuth exchange code is invalid or expired.'],
            ]);
        }

        $user = User::query()
            ->whereKey($payload['user_id'])
            ->where('role', 'player')
            ->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'code' => ['OAuth exchange code is invalid or expired.'],
            ]);
        }

        return $user;
    }

    public function frontendCallbackUrl(array $query): string
    {
        $provider = isset($query['provider']) && is_string($query['provider'])
            ? $query['provider']
            : null;

        $baseUrl = $provider && in_array($provider, $this->supportedProviders(), true)
            ? $this->frontendCallbackBaseUrl($provider)
            : '';

        if ($baseUrl === '') {
            $baseUrl = '/auth/oauth/callback';
        }

        return $baseUrl.(str_contains($baseUrl, '?') ? '&' : '?').http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    private function fetchProfile(string $provider, string $code): array
    {
        $token = $this->fetchAccessToken($provider, $code);

        return match ($provider) {
            self::PROVIDER_GOOGLE => $this->fetchGoogleProfile($token),
            self::PROVIDER_FACEBOOK => $this->fetchFacebookProfile($token),
            default => throw ValidationException::withMessages(['provider' => ['Unsupported OAuth provider.']]),
        };
    }

    private function fetchAccessToken(string $provider, string $code): string
    {
        try {
            $response = Http::asForm()->post($this->tokenEndpoint($provider), [
                'client_id' => $this->clientId($provider),
                'client_secret' => $this->clientSecret($provider),
                'redirect_uri' => $this->redirectUri($provider),
                'grant_type' => 'authorization_code',
                'code' => $code,
            ])->throw();
        } catch (ConnectionException|RequestException) {
            throw ValidationException::withMessages([
                'provider' => ['OAuth token exchange failed.'],
            ]);
        }

        $token = $response->json('access_token');

        if (! is_string($token) || $token === '') {
            throw ValidationException::withMessages([
                'provider' => ['OAuth provider did not return an access token.'],
            ]);
        }

        return $token;
    }

    private function fetchGoogleProfile(string $accessToken): array
    {
        try {
            $response = Http::withToken($accessToken)
                ->get('https://openidconnect.googleapis.com/v1/userinfo')
                ->throw();
        } catch (ConnectionException|RequestException) {
            throw ValidationException::withMessages([
                'provider' => ['Google profile request failed.'],
            ]);
        }

        return [
            'id' => (string) $response->json('sub'),
            'email' => $response->json('email'),
            'avatar_url' => $response->json('picture'),
        ];
    }

    private function fetchFacebookProfile(string $accessToken): array
    {
        try {
            $response = Http::get('https://graph.facebook.com/v20.0/me', [
                'fields' => 'id,email,picture.type(large)',
                'access_token' => $accessToken,
            ])->throw();
        } catch (ConnectionException|RequestException) {
            throw ValidationException::withMessages([
                'provider' => ['Facebook profile request failed.'],
            ]);
        }

        return [
            'id' => (string) $response->json('id'),
            'email' => $response->json('email'),
            'avatar_url' => $response->json('picture.data.url'),
        ];
    }

    private function recordAuthEvent(string $provider, User $user, bool $created, string $intent): void
    {
        $this->eventRecorder->record($created ? EventType::AUTH_PLAYER_REGISTERED : EventType::AUTH_PLAYER_LOGIN, [
            'user_id' => $user->id,
            'source' => 'player_oauth',
            'event_details' => [
                'email' => $user->email,
                'provider' => $provider,
                'intent' => $intent,
                'status' => 'success',
                'terms_accepted_at' => $user->terms_accepted_at?->toISOString(),
                'requires_email_verification' => false,
            ],
        ]);
    }

    private function ensureSupportedProvider(string $provider): void
    {
        if (! in_array($provider, $this->supportedProviders(), true)) {
            throw ValidationException::withMessages([
                'provider' => ['Unsupported OAuth provider.'],
            ]);
        }
    }

    private function ensureConfigured(string $provider): void
    {
        if (
            ! is_array($this->oauthConfig($provider))
            || $this->clientId($provider) === ''
            || $this->clientSecret($provider) === ''
        ) {
            throw ValidationException::withMessages([
                'provider' => ['OAuth provider is not configured.'],
            ]);
        }
    }

    private function normalizeEmail(mixed $email): ?string
    {
        if (! is_string($email) || trim($email) === '') {
            return null;
        }

        return mb_strtolower(trim($email));
    }

    private function normalizeProviderUserId(mixed $providerUserId): ?string
    {
        if (! is_string($providerUserId) && ! is_numeric($providerUserId)) {
            return null;
        }

        $providerUserId = trim((string) $providerUserId);

        return $providerUserId !== '' ? $providerUserId : null;
    }

    private function authorizationEndpoint(string $provider): string
    {
        return match ($provider) {
            self::PROVIDER_GOOGLE => 'https://accounts.google.com/o/oauth2/v2/auth',
            self::PROVIDER_FACEBOOK => 'https://www.facebook.com/v20.0/dialog/oauth',
        };
    }

    private function tokenEndpoint(string $provider): string
    {
        return match ($provider) {
            self::PROVIDER_GOOGLE => 'https://oauth2.googleapis.com/token',
            self::PROVIDER_FACEBOOK => 'https://graph.facebook.com/v20.0/oauth/access_token',
        };
    }

    private function scope(string $provider): string
    {
        return match ($provider) {
            self::PROVIDER_GOOGLE => 'openid email profile',
            self::PROVIDER_FACEBOOK => 'email,public_profile',
        };
    }

    private function clientId(string $provider): string
    {
        return $this->oauthConfigValue($provider, 'client_id');
    }

    private function clientSecret(string $provider): string
    {
        return $this->oauthConfigValue($provider, 'client_secret');
    }

    private function redirectUri(string $provider): string
    {
        return rtrim((string) config('app.url'), '/')."/api/player/oauth/{$provider}/callback";
    }

    private function frontendCallbackBaseUrl(string $provider): string
    {
        return rtrim((string) config('app.frontend_app_url'), '/').'/auth/oauth/callback';
    }

    private function oauthConfigValue(string $provider, string $key): string
    {
        $config = $this->oauthConfig($provider);
        $value = is_array($config) ? ($config[$key] ?? '') : '';

        return is_string($value) ? trim($value) : '';
    }

    /**
     * @return array<string, mixed>|null
     */
    private function oauthConfig(string $provider): ?array
    {
        if (array_key_exists($provider, $this->providerConfigs)) {
            return $this->providerConfigs[$provider];
        }

        $record = Provider::query()
            ->where('slug', $this->providerSlug($provider))
            ->where('type', Provider::TYPE_AUTH)
            ->where('is_active', true)
            ->first();

        $config = is_array($record?->config) && is_array($record->config['oauth'] ?? null)
            ? $record->config['oauth']
            : null;

        if (is_array($config) && ($config['provider'] ?? null) !== $provider) {
            $config = null;
        }

        $this->providerConfigs[$provider] = $config;

        return $config;
    }

    private function providerSlug(string $provider): string
    {
        return match ($provider) {
            self::PROVIDER_GOOGLE => 'google-oauth',
            self::PROVIDER_FACEBOOK => 'facebook-oauth',
        };
    }

    private function stateCacheKey(string $state): string
    {
        return "player_oauth_state:{$state}";
    }

    private function exchangeCacheKey(string $code): string
    {
        return "player_oauth_exchange:{$code}";
    }
}
