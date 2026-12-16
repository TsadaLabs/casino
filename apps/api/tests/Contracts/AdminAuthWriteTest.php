<?php

namespace Tests\Contracts;

use App\Models\Event;
use App\Models\User;
use App\Notifications\AdminRegistrationOtpNotification;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class AdminAuthWriteTest extends WriteContractCase
{
    use FixtureMailbox;

    private const EMAIL = ['email' => 'demo@example.test'];

    private const PREFIX = '/api/admin/';

    private bool $go;

    private int $step = 0;

    private array $credentials;

    protected function setUp(): void
    {
        parent::setUp();
        $this->go = getenv('WRITE_TEST_TARGET') === 'go';
        $this->credentials = self::EMAIL + ['password' => Str::random(32)];
        $this->fakeDeliveries();
        $this->createAccountMailbox();
        Notification::fake();
        config(['mail.default' => 'array', 'app.demo_mode_enabled' => false, 'app.debug' => false,
            'auth.admin_registration_otp_ttl_minutes' => 10, 'auth.admin_registration_otp_resend_cooldown_seconds' => 60,
            'auth.admin_registration_otp_max_attempts' => 5, 'auth.admin_registration_otp_resend_limit_per_day' => 5]);
        DB::table('providers')->where('type', 'email')->update(['is_active' => false]);
        DB::statement('CREATE TABLE contract_admin_profile (demo boolean NOT NULL)');
        DB::table('contract_admin_profile')->insert(['demo' => false]);
    }

    private function enableDemo(): void
    {
        config(['app.demo_mode_enabled' => true]);
        DB::table('contract_admin_profile')->update(['demo' => true]);
    }

    private function verification(): array
    {
        $admin = User::where(self::EMAIL)->sole();
        $code = $this->go
            ? $this->openEnvelope(DB::table('contract_mail')->where('user_id', $admin->id)->latest('id')->value('envelope'))
            : Notification::sent($admin, AdminRegistrationOtpNotification::class)->last()->otpCodeForTesting();
        $this->assertTrue(is_string($code) && preg_match('/^[0-9]{6}$/D', $code) === 1);

        return self::EMAIL + ['code' => $code];
    }

    private function authRequest(string $action, array $input, int $status): ?string
    {
        $this->app['auth']->forgetGuards();
        $path = self::PREFIX.$action;
        $response = $this->go
            ? Http::acceptJson()->withoutRedirecting()->timeout(9)->post('http://write-pilot:8091'.$path, $input)
            : $this->postJson($path, $input);
        $this->assertSame($status, $response->status(), $this->name().' '.$action.' '.$this->step);
        DB::purge('pgsql');
        $body = $response->json();
        $token = $body['data']['token'] ?? null;
        if ($status === 200 && $action !== 'resend-otp') {
            $saved = PersonalAccessToken::findToken($token);
            $this->assertTrue($saved !== null && $saved->tokenable->role === 'admin' && $saved->tokenable->hasVerifiedEmail());
            $this->assertSame($saved->tokenable_id, $body['data']['user']['id']);
            $this->assertSame(['*'], $saved->abilities);
            $body['data']['token'] = '<checked>';
        } else {
            $this->assertTrue($token === null);
        }
        if (isset($body['meta']['resend_available_in_seconds'])) {
            $this->assertTrue(in_array($body['meta']['resend_available_in_seconds'], range(55, 60), true));
            $body['meta']['resend_available_in_seconds'] = '<checked>';
        }
        $users = User::orderBy('id')->get()->map(fn ($user) => $user->only(['email', 'role', 'id']) + ['verified' => $user->hasVerifiedEmail()])->all();
        $admin = User::where(self::EMAIL)->first();
        $mail = $this->go ? DB::table('contract_mail')->count() : ($admin ? Notification::sent($admin, AdminRegistrationOtpNotification::class)->count() : 0);
        $this->recordResults('admin-auth-'.$this->step++, compact('body', 'mail', 'users') + [
            'events' => $this->accountMailEvents(), 'intents' => $this->orderedIntents(),
            'tokens' => DB::table('personal_access_tokens')->orderBy('id')->get(['name', 'tokenable_id', 'tokenable_type']),
        ]);

        return $token;
    }

    public function test_demo_guard_login_verification_and_revocation(): void
    {
        $this->authRequest('register', $this->credentials, 404);
        $this->authRequest('login', $this->credentials, 422);
        $this->assertDatabaseCount('users', 0);
        $this->enableDemo();
        $this->authRequest('register', ['password' => 'short'] + self::EMAIL, 422);
        $this->authRequest('register', $this->credentials, 201);
        $this->assertTrue(Hash::check($this->credentials['password'], User::sole()->password));
        $this->authRequest('register', $this->credentials, 422);
        $this->authRequest('login', $this->credentials, 403);
        $this->authRequest('resend-otp', self::EMAIL, 429);
        $this->authRequest('verify-otp', ['code' => 'abcdef'] + self::EMAIL, 422);
        $this->advance(61);
        $this->authRequest('resend-otp', self::EMAIL, 200);
        $params = $this->verification();
        $issued = $this->authRequest('verify-otp', $params, 200);
        $this->authRequest('verify-otp', $params, 422);
        $this->authRequest('resend-otp', self::EMAIL, 409);
        $this->authRequest('login', ['password' => Str::random(32)] + self::EMAIL, 422);
        $this->authRequest('login', $this->credentials, 200);
        $this->authRequest('login', $this->credentials + ['device_name' => 'web'], 200);
        $this->assertDatabaseCount('personal_access_tokens', 3);
        $this->assertDatabaseCount('wallets', 0);
        $this->assertDatabaseCount('user_rank_progress', 0);
        foreach ([200, 401] as $expected) {
            $this->app['auth']->forgetGuards();
            $response = $this->withToken($issued)->getJson(self::PREFIX.'me');
            $this->assertSame($expected, $response->status());
            User::sole()->tokens()->delete();
        }
        $this->app['auth']->forgetGuards();
        $this->withoutToken();
        $this->assertSame(200, $this->postJson(self::PREFIX.'login', $this->credentials)->status());
    }

    public function test_laravel_created_admin_can_login_without_demo_mode(): void
    {
        User::factory()->create($this->credentials + ['role' => 'admin']);
        $this->authRequest('login', $this->credentials, 200);
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_player_credentials_and_unknown_or_expired_challenges_are_rejected(): void
    {
        $user = User::factory()->create(['email' => 'player@example.test', 'role' => 'player', 'password' => $this->credentials['password']]);
        $this->authRequest('login', ['email' => $user->email] + $this->credentials, 422);
        $this->authRequest('verify-otp', ['email' => $user->email, 'code' => '123456'], 422);
        $this->authRequest('resend-otp', self::EMAIL, 422);
        $this->enableDemo();
        $this->authRequest('register', $this->credentials, 201);
        $params = $this->verification();
        $this->advance(601);
        $this->authRequest('resend-otp', self::EMAIL, 422);
        $this->authRequest('verify-otp', $params, 422);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_resend_and_invalid_attempt_limits(): void
    {
        $this->enableDemo();
        $this->authRequest('register', $this->credentials, 201);
        for ($i = 0; $i < 6; $i++) {
            $this->advance(61);
            $this->authRequest('resend-otp', self::EMAIL, $i === 5 ? 429 : 200);
        }
        for ($i = 0; $i < 5; $i++) {
            $this->authRequest('verify-otp', ['code' => 'abcdef'] + self::EMAIL, 422);
        }
        $params = $this->verification();
        $this->authRequest('verify-otp', $params, 429);
        $this->authRequest('verify-otp', $params, 422);
        $this->assertFalse(User::sole()->hasVerifiedEmail());
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_one_verification_survives_a_failed_commit_and_parallel_replay(): void
    {
        $this->enableDemo();
        $this->authRequest('register', $this->credentials, 201);
        $params = $this->verification();
        if ($this->go) {
            $url = 'http://write-pilot:8091'.self::PREFIX.'verify-otp';
            DB::table('account_challenges')->update(['purpose' => 'player']);
            $this->assertSame(422, Http::acceptJson()->withoutRedirecting()->timeout(9)->post($url, $params)->status());
            $this->assertDatabaseCount('personal_access_tokens', 0);
            $this->assertDatabaseCount('account_challenges', 1);
            DB::table('account_challenges')->update(['purpose' => 'admin']);
            DB::statement('ALTER TABLE personal_access_tokens ADD CONSTRAINT reject_token CHECK (false)');
            $this->assertSame(500, Http::acceptJson()->withoutRedirecting()->timeout(9)->post($url, $params)->status());
            $this->assertFalse(User::sole()->hasVerifiedEmail());
            $this->assertDatabaseCount('account_challenges', 1);
            DB::statement('ALTER TABLE personal_access_tokens DROP CONSTRAINT reject_token');
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn () => $pool->acceptJson()->withoutRedirecting()->timeout(9)->post($url, $params), range(1, 4)
            ));
            $this->assertEqualsCanonicalizing([200, 422, 422, 422], array_map(fn ($r) => $r->status(), $responses));
        } else {
            $this->postJson(self::PREFIX.'verify-otp', $params)->assertOk();
        }
        $this->assertTrue(User::sole()->hasVerifiedEmail());
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertSame(1, Event::where('event_type', 'otp.admin.verified')->count());
    }
}
