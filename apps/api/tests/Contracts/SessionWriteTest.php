<?php

namespace Tests\Contracts;

use App\Models\Currency;
use App\Models\Event;
use App\Models\Game;
use App\Models\Provider;
use App\Models\Session;
use App\Models\SlotegratorGame;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

class SessionWriteTest extends WriteContractCase
{
    public static function scenarios(): array
    {
        return [
            'player-demo' => ['player-demo', 201, 1, ['game.launch.success']],
            'player-real' => ['player-real', 201, 1, ['game.launch.success']],
            'player-rejected' => ['player-rejected', 422, 3, ['game.launch.provider_failure', 'game.launch.failed']],
            'player-missing' => ['player-missing', 422, 0, []],
            'success' => ['success', 201, 1, ['game.launch.success']],
            'rejected' => ['rejected', 422, 3, ['game.launch.provider_failure', 'game.launch.failed']],
            'real' => ['real', 422, 0, []],
            'disabled' => ['disabled', 422, 0, []],
            'unavailable' => ['unavailable', 422, 0, []],
            'unlinked' => ['unlinked', 422, 0, []],
        ];
    }

    #[DataProvider('scenarios')]
    public function test_demo_contract(string $case, int $status, int $attempts, array $types): void
    {
        $go = getenv('WRITE_TEST_TARGET') === 'go';
        DB::statement('CREATE TABLE contract_provider_calls (id bigserial PRIMARY KEY, payload jsonb NOT NULL)');
        $this->fakeDeliveries();
        $currency = Currency::factory()->create(['code' => 'USD', 'is_enabled' => $case !== 'disabled']);
        $game = Game::factory()->create(['name' => 'Test Game', 'slug' => 'test-game']);
        if ($case !== 'unavailable') {
            $game->currencies()->attach($currency);
        }
        Provider::create([
            'name' => 'Test', 'slug' => 'slotegrator', 'type' => 'game', 'is_active' => true,
            'config' => ['slotegrator' => [
                'base_url' => 'http://simulator:8090', 'merchant_id' => 'fixture', 'merchant_key' => bin2hex(random_bytes(32)),
            ]],
        ]);
        $uuid = '00000000-0000-4000-8000-0000000000'.(str_ends_with($case, 'rejected') ? '02' : '01');
        SlotegratorGame::create(['game_id' => $game->id, 'name' => 'Test Game', 'uuid' => $uuid, 'is_active' => $case !== 'unlinked']);
        $input = [
            'game_id' => $game->id, 'currency_id' => $currency->id, 'session_type' => in_array($case, ['real', 'player-real', 'player-rejected', 'player-missing'], true) ? 'real' : 'demo',
            'device' => 'mobile', 'language' => 'fr', 'return_url' => 'https://example.test/exit',
        ];
        $uri = '/api/public/sessions';
        $headers = [];
        $extra = [];
        if (str_starts_with($case, 'player-')) {
            $uri = '/api/player/sessions';
            $player = User::factory()->create(['role' => 'player', 'email' => 'launch@example.test']);
            $headers = ['Authorization' => 'Bearer '.$player->createToken('fixture')->plainTextToken];
            if ($input['session_type'] === 'real' && $case !== 'player-missing') {
                Wallet::create(['user_id' => $player->id, 'currency_id' => $currency->id, 'type' => 'funds']);
                $extra = ['currency' => 'USD', 'player_id' => (string) $player->id, 'player_name' => 'player-'.$player->id, 'email' => $player->email];
            }
        }
        if ($go) {
            $response = Http::withHeaders($headers)->acceptJson()->withoutRedirecting()->timeout(10)->post('http://write-pilot:8091'.$uri, $input);
            $this->assertSame($status, $response->status());
            $body = $response->json();
        } else {
            $body = $this->postJson($uri, $input, $headers)->assertStatus($status)->json();
        }

        DB::purge('pgsql');
        DB::purge('slotegrator');
        $this->assertSame(1, SlotegratorGame::where('uuid', $uuid)->count());
        $this->assertDatabaseCount('ledger_entries', 0);
        $this->assertDatabaseCount('transactions', 0);
        $calls = DB::table('contract_provider_calls')->orderBy('id')->pluck('payload')->map(fn ($v) => json_decode($v, true))->all();
        $this->assertCount($attempts, $calls);
        $session = Session::query()->first();
        $this->assertDatabaseCount('game_sessions', $attempts || $case === 'unlinked' ? 1 : 0);
        foreach ($calls as $call) {
            $this->assertEquals([
                'game_uuid' => $uuid, 'session_id' => (string) $session->id,
                'device' => 'mobile', 'language' => 'fr', 'return_url' => 'https://example.test/exit',
            ] + $extra, $call);
        }
        if (in_array($case, ['success', 'player-demo', 'player-real'], true)) {
            $this->assertSame('https://launch.example.test/'.$input['session_type'], $body['data']['redirect_url']);
        } elseif (str_ends_with($case, 'rejected')) {
            $this->assertSame('provider_contract_not_enabled', $body['error_code']);
            $this->assertTrue(Str::isUuid($body['error_id']));
        } else {
            $this->assertArrayHasKey('errors', $body);
        }

        $events = Event::orderBy('id')->get();
        $this->assertSame($types, $events->pluck('event_type')->all());
        $audit = [];
        foreach ($events as $event) {
            $this->assertTrue(Str::isUuid($event->event_id));
            $this->assertSame($body['error_id'] ?? null, $event->incident_id);
            $entry = $event->only(['event_type', 'user_id', 'event_details', 'error_code', 'provider_name', 'source']);
            if (isset($body['error_id'])) {
                $this->assertSame($body['error_id'], $entry['event_details']['incident_id']);
                $entry['event_details']['incident_id'] = '<uuid>';
            }
            $audit[] = $entry;
        }
        $deliveries = $this->deliveryIntents();
        $this->assertCount(2 * count($types), $deliveries);
        $state = $session?->only(['user_id', 'game_id', 'currency_id', 'session_type', 'redirect_url', 'status', 'error_code']);
        $failed = $session?->failed_at !== null;
        if (isset($body['error_id'])) {
            $body['error_id'] = '<uuid>';
        }
        $this->recordResults($case, compact('status', 'body', 'calls', 'state', 'failed', 'audit', 'deliveries'));
    }
}
