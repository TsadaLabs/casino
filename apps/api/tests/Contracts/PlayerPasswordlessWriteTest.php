<?php

namespace Tests\Contracts;

use App\Contracts\SmsSender;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Event;
use App\Models\User;
use App\Models\UserRankProgress;
use App\Notifications\PlayerPasswordlessOtpNotification;
use App\Settings\SecuritySettings;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class PlayerPasswordlessWriteTest extends WriteContractCase
{
    use FixtureMailbox;

    private const PREFIX = '/api/player/auth/';

    private const REGISTER = ['identifier' => '  Challenge@Example.test ', 'intent' => 'register', 'terms_accepted' => true, 'device_name' => 'web'];

    private bool $go;

    private ?SmsSender $sms = null;

    private int $step = 0;

    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->go = getenv('WRITE_TEST_TARGET') === 'go';
        $this->fakeDeliveries();
        Notification::fake();
        config(['mail.default' => 'array', 'app.debug' => false, 'auth.player_passwordless_otp_ttl_minutes' => 5,
            'auth.player_passwordless_otp_resend_cooldown_seconds' => 30, 'auth.player_passwordless_otp_resend_limit' => 5,
            'auth.player_passwordless_otp_max_attempts' => 5, 'auth.player_passwordless_otp_start_limit_per_hour' => 5]);
        DB::table('providers')->where('type', 'email')->update(['is_active' => false]);
        Country::create(['code' => 'MT', 'name' => 'Malta', 'is_enabled' => true, 'is_restricted' => false]);
        Country::create(['code' => 'CY', 'name' => 'Cyprus', 'is_enabled' => true, 'is_restricted' => true]);
        foreach (['EUR', 'USD', 'GBP'] as $i => $code) {
            Currency::factory()->create(['code' => $code, 'symbol' => $code, 'name' => $code, 'precision' => 2,
                'sort_order' => $i, 'is_default' => $i === 1, 'is_enabled' => $i !== 2]);
        }
        $this->createMailbox();
        DB::statement('CREATE TABLE contract_login_mail (id bigserial PRIMARY KEY, challenge uuid NOT NULL, address text NOT NULL, envelope text NOT NULL, channel text NOT NULL)');
        DB::statement('CREATE TABLE login_limits (bucket text PRIMARY KEY, hits integer NOT NULL, expires bigint NOT NULL, limited boolean NOT NULL DEFAULT false)');
        DB::statement('CREATE TABLE login_challenges (id uuid PRIMARY KEY, channel text NOT NULL, address text NOT NULL, intent text NOT NULL, device text NOT NULL,
            country_id bigint, terms timestamptz, code_hash text NOT NULL, attempts integer NOT NULL, resends integer NOT NULL, last_sent bigint NOT NULL, expires bigint NOT NULL)');
    }

    private function advance(int $seconds): void
    {
        if ($this->go) {
            DB::update('UPDATE login_challenges SET last_sent=last_sent-?,expires=expires-?', [$seconds, $seconds]);
            DB::update('UPDATE login_limits SET expires=expires-?', [$seconds]);
        } else {
            $this->travel($seconds)->seconds();
        }
    }

    private function verification(string $id): array
    {
        if ($this->go) {
            $letter = DB::table('contract_login_mail')->where('challenge', $id)->latest('id')->first();
            $this->assertSame($this->sms ? 'phone' : 'email', $letter->channel);
            $this->assertSame($this->sms ? '+2348012345678' : 'challenge@example.test', $letter->address);
            $code = $this->openEnvelope($letter->envelope);
        } elseif ($this->sms) {
            $this->assertSame('+2348012345678', $this->sms->phone);
            $code = $this->sms->code;
        } else {
            $code = null;
            Notification::assertSentOnDemand(PlayerPasswordlessOtpNotification::class,
                function ($notification, $channels, $notifiable) use (&$code) {
                    $this->assertSame('challenge@example.test', $notifiable->routes['mail']);
                    $code = $notification->otpCodeForTesting();

                    return true;
                });
        }
        $this->assertTrue(is_string($code) && preg_match('/^[0-9]{6}$/D', $code) === 1);

        return ['challenge_id' => $id, 'code' => $code];
    }

    private function requestAuth(string $action, array $input, int $status = 200, string $country = 'MT'): array
    {
        $this->app['auth']->forgetGuards();
        $headers = ['CF-IPCountry' => $country];
        $path = self::PREFIX.$action;
        $response = $this->go
            ? Http::acceptJson()->withHeaders($headers)->withoutRedirecting()->timeout(9)->post('http://write-pilot:8091'.$path, $input)
            : $this->postJson($path, $input, $headers);
        DB::purge('pgsql');
        $this->assertSame($status, $response->status(), $this->name().' '.$action.' '.$this->step);
        if ($status === 429) {
            $retry = $this->go ? $response->header('Retry-After') : $response->headers->get('Retry-After');
            $this->assertTrue((int) $retry > 0 && (int) $retry <= 3600);
        }
        $body = $response->json();
        $raw = $body['data'] ?? [];
        if (isset($raw['challenge_id'])) {
            $id = $raw['challenge_id'];
            $this->assertTrue(Str::isUuid($id));
            if ($action === 'start') {
                $this->assertArrayNotHasKey($id, $this->ids);
                $this->ids[$id] = count($this->ids);
            } else {
                $this->assertSame($input['challenge_id'], $id);
            }
            $body['data']['challenge_id'] = $this->ids[$id];
        }
        if ($status === 451) {
            $this->assertStringStartsWith('country_blocked_', $body['incident_id']);
            $body['incident_id'] = '<checked>';
        }
        if ($action === 'resend' && isset($body['errors']['challenge_id']) && str_starts_with($body['message'], 'You can request')) {
            $this->assertMatchesRegularExpression('/^You can request a new code in (30|2[5-9]) seconds\.$/', $body['message']);
            $this->assertSame($body['message'], $body['errors']['challenge_id'][0]);
            $body['message'] = $body['errors']['challenge_id'][0] = '<cooldown>';
        }
        if ($action === 'verify' && $status === 200) {
            $this->checkSession($body);
        } else {
            $this->assertArrayNotHasKey('token', $raw);
        }
        $this->snapshot($body);

        return $raw;
    }

    private function checkSession(array &$body): void
    {
        $player = User::sole();
        $token = PersonalAccessToken::findToken($body['data']['token']);
        $this->assertTrue($token !== null && $token->tokenable->is($player));
        $this->assertSame(['*'], $token->abilities);
        $this->assertNull($token->expires_at);
        $body['data']['token'] = '<checked>';
        $user = &$body['data']['user'];
        $this->assertSame($player->id, $user['id']);
        $this->assertSame($player->username, $user['username']);
        if ($player->username !== 'returning') {
            $this->assertMatchesRegularExpression('/^[A-Z][a-z]+[A-Z][a-z]+[0-9]{4,6}$/D', $player->username);
            $user['username'] = '<generated>';
        }
        foreach (['terms_accepted_at', 'email_verified_at', 'phone_verified_at'] as $key) {
            $this->assertSame($player->{$key}?->toISOString(), $user[$key]);
            $user[$key] = $user[$key] !== null;
        }
        $this->assertSame(UserRankProgress::sole()->rank_assigned_at->toISOString(), $user['rank']['rank_assigned_at']);
        $user['rank']['rank_assigned_at'] = '<checked>';
    }

    private function snapshot(array $body): void
    {
        $events = Event::orderBy('id')->get()->map(function ($event) {
            $data = $event->only(['user_id', 'source', 'event_type', 'event_details', 'provider_name', 'incident_id']);
            $details = &$data['event_details'];
            if (isset($details['incident_id'])) {
                $this->assertSame($data['incident_id'], $details['incident_id']);
                $this->assertStringStartsWith('email_verification_', $details['incident_id']);
                $data['incident_id'] = $details['incident_id'] = '<checked>';
            }
            if (isset($details['challenge_id'])) {
                $this->assertArrayHasKey($details['challenge_id'], $this->ids);
                $details['challenge_id'] = $this->ids[$details['challenge_id']];
            }
            if (isset($details['terms_accepted_at'])) {
                $this->assertSame(User::findOrFail($event->user_id)->terms_accepted_at->timestamp, strtotime($details['terms_accepted_at']));
                $details['terms_accepted_at'] = '<checked>';
            }

            return $data;
        })->all();
        $mail = $this->go ? DB::table('contract_login_mail')->count() : Notification::sent(new \Illuminate\Notifications\AnonymousNotifiable, PlayerPasswordlessOtpNotification::class)->count();
        if ($this->sms && ! $this->go) {
            $mail += $this->sms->sent;
        }
        $this->recordResults('login-'.$this->step++, compact('body', 'events', 'mail') + [
            'intents' => $this->orderedIntents(),
            'accounts' => DB::table('users')->orderBy('id')->get(['id', 'email', 'phone', 'role', 'country_id', 'selected_wallet_id']),
            'wallets' => DB::table('wallets')->orderBy('id')->get(['id', 'user_id', 'type', 'currency_id', 'balance_minor']),
            'tokens' => DB::table('personal_access_tokens')->orderBy('id')->get(['name', 'tokenable_id', 'tokenable_type']),
        ]);
    }

    public function test_registration_renews_and_issues_one_revocable_session(): void
    {
        $id = $this->requestAuth('start', self::REGISTER)['challenge_id'];
        $this->assertDatabaseCount('users', 0);
        $this->requestAuth('resend', ['challenge_id' => $id], 422);
        $this->advance(280);
        $this->requestAuth('resend', ['challenge_id' => $id]);
        $this->advance(31);
        $verify = $this->verification($id);
        $this->requestAuth('verify', $verify, 451, 'CY');
        $session = $this->requestAuth('verify', $verify);
        $this->requestAuth('verify', $verify, 422);
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertSame(['USD', 'EUR'], array_column(array_column($session['user']['wallets'], 'currency'), 'code'));
        $this->assertTrue($session['user']['wallets'][0]['is_selected']);
        $this->assertTrue(User::sole()->hasVerifiedEmail());
        $this->assertNull(User::sole()->password);
        $this->assertSame(Country::where('code', 'MT')->value('id'), User::sole()->country_id);
        foreach ([200, 401] as $expected) {
            $this->app['auth']->forgetGuards();
            $response = $this->withToken($session['token'])->getJson('/api/player/me');
            $this->assertSame($expected, $response->status());
            User::sole()->tokens()->delete();
        }
    }

    public function test_login_and_registration_of_a_returning_player(): void
    {
        $player = User::factory()->unverified()->create(['email' => 'challenge@example.test', 'username' => 'returning',
            'role' => 'player', 'terms_accepted_at' => null, 'country_id' => null]);
        foreach ([['intent' => 'login', 'identifier' => 'challenge@example.test'], self::REGISTER] as $input) {
            $id = $this->requestAuth('start', $input)['challenge_id'];
            $this->requestAuth('verify', $this->verification($id));
            $this->assertTrue($player->fresh()->hasVerifiedEmail());
            $this->assertSame($input['intent'] === 'register', $player->fresh()->terms_accepted_at !== null);
        }
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('personal_access_tokens', 2);
    }

    public function test_unknown_login_and_admin_identity_consume_codes_without_issuing_tokens(): void
    {
        $id = $this->requestAuth('start', ['intent' => 'login', 'identifier' => 'challenge@example.test'])['challenge_id'];
        $this->requestAuth('verify', $this->verification($id), 422);
        $this->assertDatabaseCount('users', 0);
        $admin = User::factory()->unverified()->create(['role' => 'admin', 'email' => 'challenge@example.test', 'country_id' => null]);
        $id = $this->requestAuth('start', self::REGISTER)['challenge_id'];
        $verify = $this->verification($id);
        $this->requestAuth('verify', $verify, 422);
        $this->requestAuth('verify', $verify, 422);
        $this->assertFalse($admin->fresh()->hasVerifiedEmail());
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_denials_attempts_expiry_and_resend_limit(): void
    {
        $this->requestAuth('start', self::REGISTER, 451, 'CY');
        $this->requestAuth('start', ['terms_accepted' => false] + self::REGISTER, 422);
        $this->requestAuth('start', ['identifier' => 'bad'] + self::REGISTER, 422);
        $this->requestAuth('start', ['intent' => 'bad'] + self::REGISTER, 422);
        $this->requestAuth('resend', ['challenge_id' => 'invalid'], 422);
        $id = $this->requestAuth('start', self::REGISTER)['challenge_id'];
        $verify = $this->verification($id);
        $this->requestAuth('verify', ['code' => 'abcdef'] + $verify, 422);
        $wrong = $verify['code'] === '000000' ? '000001' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->requestAuth('verify', ['code' => $wrong] + $verify, 422);
        }
        $this->requestAuth('verify', $verify, 422);
        $this->requestAuth('verify', $verify, 422);
        $this->advance(61);
        $id = $this->requestAuth('start', self::REGISTER)['challenge_id'];
        for ($i = 0; $i < 6; $i++) {
            $this->advance(31);
            $this->requestAuth('resend', ['challenge_id' => $id], $i === 5 ? 422 : 200);
        }
        $this->advance(301);
        $this->requestAuth('resend', ['challenge_id' => $id], 422);
        $this->requestAuth('verify', $this->verification($id), 422);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_identifier_and_address_buckets_are_independent(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->requestAuth('start', $i % 2 ? ['identifier' => 'challenge@example.test'] + self::REGISTER : self::REGISTER);
        }
        $this->requestAuth('start', self::REGISTER, 429);
        for ($i = 0; $i < 5; $i++) {
            $this->requestAuth('start', ['identifier' => "other{$i}@example.test"] + self::REGISTER, $i === 4 ? 429 : 200);
        }
        $this->advance(61);
        $this->requestAuth('start', self::REGISTER, 429);
        $this->advance(3601);
        $this->requestAuth('start', self::REGISTER);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_shared_guest_throttle_keeps_the_higher_verification_count(): void
    {
        $id = (string) Str::uuid();
        $params = ['challenge_id' => $id, 'code' => '000000'];
        for ($i = 0; $i < 20; $i++) {
            $this->requestAuth('verify', $params, 422);
            if ($i === 9 || $i === 19) {
                $this->requestAuth('resend', ['challenge_id' => $id], 429);
            }
        }
        $this->requestAuth('verify', $params, 429);
        $this->advance(61);
        $this->requestAuth('verify', $params, 422);
    }

    public function test_failure_recovery_and_simultaneous_verifications_issue_one_token(): void
    {
        if ($this->go) {
            DB::statement('ALTER TABLE contract_login_mail ADD CONSTRAINT reject_mail CHECK (false)');
            $this->postToPilot('start', self::REGISTER, 503);
            $this->assertDatabaseCount('login_challenges', 0);
            $this->assertDatabaseCount('events', 0);
            DB::statement('ALTER TABLE contract_login_mail DROP CONSTRAINT reject_mail');
        }
        $id = $this->requestAuth('start', self::REGISTER)['challenge_id'];
        $verify = $this->verification($id);
        if ($this->go) {
            DB::statement('ALTER TABLE personal_access_tokens ADD CONSTRAINT reject_token CHECK (false)');
            $this->postToPilot('verify', $verify, 500);
            $this->assertDatabaseCount('login_challenges', 1);
            $this->assertDatabaseCount('users', 0);
            $this->assertDatabaseCount('wallets', 0);
            $this->assertDatabaseCount('user_rank_progress', 0);
            $this->assertDatabaseCount('events', 2);
            DB::statement('ALTER TABLE personal_access_tokens DROP CONSTRAINT reject_token');
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn () => $pool->acceptJson()->timeout(9)->withoutRedirecting()
                    ->post('http://write-pilot:8091'.self::PREFIX.'verify', $verify), range(1, 4)
            ));
            $this->assertEqualsCanonicalizing([200, 422, 422, 422], array_map(fn ($response) => $response->status(), $responses));
            $this->assertDatabaseCount('login_challenges', 0);
            $body = collect($responses)->first(fn ($r) => $r->status() === 200)->json();
            $this->checkSession($body);
        } else {
            $this->postJson(self::PREFIX.'verify', $verify)->assertOk();
        }
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('wallets', 2);
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertSame(1, Event::where('event_type', 'otp.player.verified')->count());
        $this->assertSame(1, Event::where('event_type', 'auth.player.registered')->count());
    }

    private function usePhoneFlow(): void
    {
        $settings = app(SecuritySettings::class);
        $settings->registration_flow = SecuritySettings::REGISTRATION_FLOW_PHONE;
        $settings->save();
        $this->sms = new class implements SmsSender
        {
            public int $sent = 0;

            public bool $offline = false;

            public string $phone = '';

            public string $code = '';

            public function send(string $phone, string $message): void
            {
                if ($this->offline) {
                    throw new \RuntimeException('Fixture unavailable.');
                }
                $this->phone = $phone;
                preg_match('/\b([0-9]{6})\b/', $message, $matches);
                $this->code = $matches[1] ?? '';
                $this->sent++;
            }
        };
        $this->app->instance(SmsSender::class, $this->sms);
    }

    public function test_phone_registration_keeps_original_channel_and_login_reuses_account(): void
    {
        $this->usePhoneFlow();
        $this->requestAuth('start', ['identifier' => '06123456789'] + self::REGISTER, 422);
        $start = $this->requestAuth('start', ['identifier' => '0801 234 5678'] + self::REGISTER);
        $this->assertSame('+234801***5678', $start['masked_identifier']);
        $id = $start['challenge_id'];
        $settings = app(SecuritySettings::class);
        $settings->registration_flow = SecuritySettings::REGISTRATION_FLOW_EMAIL;
        $settings->save();
        $this->advance(31);
        $this->requestAuth('resend', ['challenge_id' => $id]);
        $verify = $this->verification($id);
        $this->requestAuth('verify', $verify);
        $this->requestAuth('verify', $verify, 422);
        $player = User::sole();
        $this->assertTrue($player->hasVerifiedPhone());
        $this->assertNull($player->email);
        $this->assertNull($player->email_verified_at);
        $this->assertSame('+2348012345678', $player->phone);
        $settings->registration_flow = SecuritySettings::REGISTRATION_FLOW_PHONE;
        $settings->save();
        $start = $this->requestAuth('start', ['identifier' => '+234-8012345678', 'intent' => 'login']);
        $this->requestAuth('verify', $this->verification($start['challenge_id']));
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('wallets', 2);
        $this->assertDatabaseCount('personal_access_tokens', 2);
        Notification::assertNothingSent();
    }

    public function test_phone_delivery_failure_keeps_the_previous_code_valid(): void
    {
        $this->usePhoneFlow();
        $input = ['identifier' => '8012345678'] + self::REGISTER;
        $this->setSmsOffline(true);
        $this->requestAuth('start', $input, 503);
        $this->setSmsOffline(false);
        $id = $this->requestAuth('start', $input)['challenge_id'];
        $verify = $this->verification($id);
        $this->advance(31);
        $this->setSmsOffline(true);
        $this->requestAuth('resend', ['challenge_id' => $id], 503);
        $this->requestAuth('verify', $verify);
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertTrue(User::sole()->hasVerifiedPhone());
    }

    private function setSmsOffline(bool $offline): void
    {
        $this->sms->offline = $offline;
        if ($this->go) {
            DB::statement($offline
                ? 'ALTER TABLE contract_login_mail ADD CONSTRAINT sms_offline CHECK (false) NOT VALID'
                : 'ALTER TABLE contract_login_mail DROP CONSTRAINT sms_offline');
        }
    }

    private function postToPilot(string $action, array $params, int $status): void
    {
        $response = Http::acceptJson()->timeout(9)->withoutRedirecting()
            ->post('http://write-pilot:8091'.self::PREFIX.$action, $params);
        $this->assertSame($status, $response->status());
        $this->assertArrayNotHasKey('token', $response->json('data') ?? []);
    }
}
