<?php

namespace Tests\Contracts;

use App\Models\Event;
use App\Models\User;
use App\Models\UserRankProgress;
use App\Notifications\PlayerRegistrationOtpNotification;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

class PlayerEmailWriteTest extends WriteContractCase
{
    use FixtureMailbox;

    private const PREFIX = '/api/player/email-verification/';

    private int $step = 0;

    private User $player;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDeliveries();
        Notification::fake();
        DB::table('providers')->where('type', 'email')->update(['is_active' => false]);
        config(['mail.default' => 'array', 'auth.player_registration_otp_ttl_minutes' => 10, 'auth.player_registration_otp_resend_cooldown_seconds' => 60,
            'auth.player_registration_otp_max_attempts' => 5, 'auth.player_registration_otp_resend_limit_per_day' => 5]);
        $this->player = User::factory()->unverified()->create(['role' => 'player', 'username' => 'fixture', 'email' => 'verify@example.test']);
        $this->token = $this->player->createToken('fixture')->plainTextToken;
        $this->createAccountMailbox();
    }

    private function code(): string
    {
        if (getenv('WRITE_TEST_TARGET') === 'go') {
            $encrypted = DB::table('contract_mail')->where('user_id', $this->player->id)->latest('id')->value('envelope');
            $value = $this->openEnvelope($encrypted);
        } else {
            $notice = Notification::sent($this->player, PlayerRegistrationOtpNotification::class)->last();
            $value = (new \ReflectionProperty($notice, 'otpCode'))->getValue($notice);
        }
        $this->assertTrue(is_string($value) && preg_match('/^[0-9]{6}$/D', $value) === 1);

        return $value;
    }

    private function otp(string $action, int $status, array $input = [], ?string $token = null): void
    {
        $this->app['auth']->forgetGuards();
        $token ??= $this->token;
        $uri = self::PREFIX.$action;
        $headers = ['Accept' => 'application/json'];
        if ($token !== '') {
            $headers['Authorization'] = 'Bearer '.$token;
        }
        $go = getenv('WRITE_TEST_TARGET') === 'go';
        $response = $go
            ? Http::withHeaders($headers)->withoutRedirecting()->timeout(8)->post('http://write-pilot:8091'.$uri, $input)
            : $this->postJson($uri, $input, $headers);
        $this->assertSame($status, $response->status(), $action.' '.$this->step);
        DB::purge('pgsql');
        $body = $response->json();
        $verified = $this->player->fresh()->email_verified_at;
        if (isset($body['data']['user'])) {
            $this->assertSame($verified->toISOString(), $body['data']['user']['email_verified_at']);
            $this->assertSame(UserRankProgress::sole()->rank_assigned_at->toISOString(), $body['data']['user']['rank']['rank_assigned_at']);
            $body['data']['user']['email_verified_at'] = $body['data']['user']['rank']['rank_assigned_at'] = '<checked>';
        }
        if (isset($body['meta']['resend_available_in_seconds'])) {
            $this->assertTrue(in_array($body['meta']['resend_available_in_seconds'], range(55, 60), true));
            $body['meta']['resend_available_in_seconds'] = '<checked>';
        }
        $events = $this->accountMailEvents();
        $mail = $go ? DB::table('contract_mail')->count() : Notification::sent($this->player, PlayerRegistrationOtpNotification::class)->count();
        $intents = $this->orderedIntents();
        $this->recordResults('email-'.$this->step++, compact('body', 'events', 'mail') + ['verified' => $verified !== null,
            'intents' => $intents, 'tokens' => DB::table('personal_access_tokens')->count()]);
    }

    public function test_email_code_is_bound_to_the_player_and_consumed_once(): void
    {
        $other = User::factory()->unverified()->create(['role' => 'player'])->createToken('fixture')->plainTextToken;
        $this->otp('request', 401, [], '');
        $this->otp('verify', 422);
        $this->otp('verify', 422, ['code' => 'short']);
        $this->otp('request', 200);
        $this->otp('request', 429);
        $code = $this->code();
        $this->otp('verify', 422, ['code' => $code], $other);
        $this->otp('verify', 422, ['code' => 'abcdef']);
        if (getenv('WRITE_TEST_TARGET') === 'go') {
            DB::statement("ALTER TABLE event_deliveries ADD CONSTRAINT reject_intent CHECK (kind <> 'rules') NOT VALID");
            $response = Http::acceptJson()->withoutRedirecting()->timeout(8)->withToken($this->token)
                ->post('http://write-pilot:8091'.self::PREFIX.'verify', ['code' => $code]);
            $this->assertSame(500, $response->status());
            $this->assertFalse($this->player->fresh()->hasVerifiedEmail());
            $this->assertSame(0, Event::where('event_type', 'otp.player.verified')->count());
            $this->assertDatabaseCount('account_challenges', 1);
            DB::statement('ALTER TABLE event_deliveries DROP CONSTRAINT reject_intent');
        }
        $this->otp('verify', 200, ['code' => $code]);
        $this->otp('verify', 422, ['code' => $code]);
        $this->otp('request', 409);
        $this->assertSame(1, Event::where('event_type', 'otp.player.verified')->count());
    }

    public function test_expiration_attempts_and_resends(): void
    {
        $this->otp('request', 200);
        $code = $this->code();
        $this->advance(601);
        $this->otp('verify', 422, ['code' => $code]);
        $this->otp('request', 200);
        for ($i = 0; $i < 5; $i++) {
            $this->otp('verify', 422, ['code' => 'abcdef']);
        }
        $this->otp('verify', 429, ['code' => $this->code()]);
        $this->otp('request', 200);
        for ($i = 0; $i < 5; $i++) {
            $this->advance(61);
            $this->otp('request', 200);
        }
        $this->advance(61);
        $this->otp('request', 429);
        $code = $this->code();
        if (getenv('WRITE_TEST_TARGET') === 'go') {
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn () => $pool->acceptJson()->timeout(8)->withoutRedirecting()->withToken($this->token)
                    ->post('http://write-pilot:8091'.self::PREFIX.'verify', ['code' => $code]), range(1, 4)
            ));
            $this->assertEqualsCanonicalizing([200, 422, 422, 422], array_map(fn ($response) => $response->status(), $responses));
            $this->assertDatabaseCount('account_challenges', 0);
        } else {
            $this->withToken($this->token)->postJson(self::PREFIX.'verify', ['code' => $code])->assertOk();
        }
        $this->assertSame(1, Event::where('event_type', 'otp.player.verified')->count());
        $this->assertTrue($this->player->fresh()->hasVerifiedEmail());
    }
}
