<?php

namespace Tests\Contracts;

use App\Models\Currency;
use App\Models\Event;
use App\Models\Provider;
use App\Models\User;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class OAuthWriteTest extends WriteContractCase
{
    private bool $go;

    protected function setUp(): void
    {
        parent::setUp();
        $this->go = getenv('WRITE_TEST_TARGET') === 'go';
        $this->fakeDeliveries();
        config(['app.url' => 'https://api.example.test', 'app.frontend_app_url' => 'https://app.example.test']);
        Currency::factory()->create(['code' => 'USD', 'name' => 'USD', 'symbol' => 'USD', 'precision' => 2, 'is_enabled' => true, 'sort_order' => 0, 'is_default' => true]);
        DB::statement('CREATE TABLE oauth_state(digest text primary key,provider text,intent text,country_id bigint,terms timestamptz,expires timestamptz)');
        DB::statement('CREATE TABLE oauth_exchange(digest text primary key,user_id bigint,expires timestamptz)');
        DB::statement("CREATE TABLE contract_oauth_profiles(digest text primary key,provider text,subject text,email text,avatar text,expires timestamptz default now()+interval '60 seconds')");
        foreach (['google', 'facebook'] as $name) {
            Provider::create(['name' => $name, 'slug' => $name.'-oauth', 'type' => 'auth', 'is_active' => true, 'config' => ['oauth' => ['provider' => $name, 'client_id' => $name.'-fixture', 'client_secret' => Str::random(32)]]]);
        }
        if (! $this->go) {
            Http::preventStrayRequests();
            Http::fake([
                'https://oauth2.googleapis.com/token' => Http::response(['access_token' => Str::random(18)]),
                'https://graph.facebook.com/v20.0/oauth/access_token' => Http::response(['access_token' => Str::random(18)]),
                'https://openidconnect.googleapis.com/v1/userinfo' => Http::response(['sub' => 'fixture', 'email' => 'Google@Example.test']),
                'https://graph.facebook.com/v20.0/me*' => Http::response(['id' => 'fixture', 'email' => 'Facebook@Example.test']),
            ]);
        }
    }

    private function redirect(string $provider, string $action, array $input): array
    {
        $path = "/api/player/oauth/$provider/$action?".http_build_query($input);
        $r = $this->go ? Http::acceptJson()->withoutRedirecting()->timeout(6)->get('http://write-pilot:8091'.$path) : $this->getJson($path);
        $this->assertSame(302, $r->status(), $action);
        $location = $this->go ? $r->header('Location') : $r->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertFalse(isset($query['token']));
        $this->assertSame($action === 'callback' ? 'https://app.example.test/auth/oauth/callback' : ($provider === 'google' ? 'https://accounts.google.com/o/oauth2/v2/auth' : 'https://www.facebook.com/v20.0/dialog/oauth'), explode('?', $location)[0]);

        return $query;
    }

    private function start(string $provider, string $intent): string
    {
        $params = $this->redirect($provider, 'redirect', ['intent' => $intent, 'terms_accepted' => '1']);
        $this->assertTrue(strlen($params['state']) === 48);
        $state = $params['state'];
        unset($params['state']);
        $this->recordResults('redirect-'.$provider, ['params' => $params]);

        return $state;
    }

    private function oauthCallback(string $provider, string $state): array
    {
        $code = Str::random(32);
        if ($this->go) {
            DB::table('contract_oauth_profiles')->insert(['digest' => hash('sha256', $code), 'provider' => $provider, 'subject' => 'fixture', 'email' => $provider.'@example.test']);
        }
        $query = $this->redirect($provider, 'callback', compact('state', 'code'));
        $this->recordResults('callback-'.$provider, ['redirect' => array_diff_key($query, ['code' => true])]);

        return $query;
    }

    private function exchange(string $code, int $status): void
    {
        $path = '/api/player/oauth/exchange';
        $r = $this->go ? Http::acceptJson()->withoutRedirecting()->timeout(6)->post('http://write-pilot:8091'.$path, compact('code')) : $this->postJson($path, compact('code'));
        $this->assertSame($status, $r->status());
        $body = $r->json();
        if ($status === 200) {
            $u = User::sole();
            $this->assertTrue(PersonalAccessToken::findToken($body['data']['token'])?->tokenable->is($u) === true);
            unset($body['data']['token']);
            $user = &$body['data']['user'];
            $this->assertSame($u->username, $user['username']);
            $this->assertSame($u->email_verified_at->toISOString(), $user['email_verified_at']);
            $this->assertSame($u->terms_accepted_at->toISOString(), $user['terms_accepted_at']);
            unset($user['username'],$user['email_verified_at'],$user['terms_accepted_at'],$user['rank']['rank_assigned_at']);
        }
        $this->recordResults('exchange-'.$status, compact('body') + ['accounts' => DB::table('social_accounts')->get(['user_id', 'provider', 'provider_user_id', 'email', 'avatar_url']), 'events' => Event::orderBy('id')->get(['user_id', 'event_type', 'source']), 'intents' => $this->deliveryIntents(), 'tokens' => DB::table('personal_access_tokens')->count()]);
    }

    public function test_registration_login_and_replay(): void
    {
        foreach (['register', 'login'] as $intent) {
            $state = $this->start('google', $intent);
            $query = $this->oauthCallback('google', $state);
            $this->assertTrue(isset($query['code']) && strlen($query['code']) === 64);
            $this->assertSame('oauth_failed', $this->oauthCallback('google', $state)['error']);
            $this->exchange($query['code'], 200);
            $this->exchange($query['code'], 422);
        }
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('wallets', 1);
        $this->assertDatabaseCount('personal_access_tokens', 2);
    }

    public function test_provider_binding_expiry_and_role_change(): void
    {
        $state = $this->start('google', 'register');
        $this->assertSame('oauth_failed', $this->oauthCallback('facebook', $state)['error']);
        $this->assertSame('oauth_failed', $this->oauthCallback('google', $state)['error']);
        $this->assertSame('oauth_failed', $this->oauthCallback('facebook', $this->start('facebook', 'login'))['error']);
        $query = $this->oauthCallback('facebook', $this->start('facebook', 'register'));
        if ($this->go) {
            DB::statement("UPDATE oauth_exchange SET expires=now()-interval '1 second'");
        } else {
            $this->travel(301)->seconds();
        }
        $this->exchange($query['code'], 422);
        $query = $this->oauthCallback('facebook', $this->start('facebook', 'login'));
        User::sole()->update(['role' => 'admin']);
        $this->exchange($query['code'], 422);
        User::sole()->update(['role' => 'player']);
        $this->exchange($query['code'], 422);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_only_one_session_for_concurrent_exchange(): void
    {
        $code = $this->oauthCallback('facebook', $this->start('facebook', 'register'))['code'];
        if ($this->go) {
            $responses = Http::pool(fn (Pool $pool) => array_map(fn () => $pool->acceptJson()->withoutRedirecting()->timeout(6)->post('http://write-pilot:8091/api/player/oauth/exchange', ['code' => $code]), range(1, 4)));
            $this->assertEqualsCanonicalizing([200, 422, 422, 422], array_map(fn ($r) => $r->status(), $responses));
        } else {
            $this->assertSame(200, $this->postJson('/api/player/oauth/exchange', compact('code'))->status());
        }
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }
}
