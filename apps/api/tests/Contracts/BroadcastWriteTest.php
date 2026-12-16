<?php

namespace Tests\Contracts;

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Http;

class BroadcastWriteTest extends WriteContractCase
{
    private const PATH = '/api/broadcasting/auth';

    public function test_private_channel_authorization_and_signatures(): void
    {
        $go = getenv('WRITE_TEST_TARGET') === 'go';
        // Public test vector only. The driver signs locally without a socket server.
        config(['app.debug' => false, 'broadcasting.default' => 'contract', 'broadcasting.connections.contract' => [
            'driver' => 'reverb', 'key' => 'fixture', 'app_id' => 'fixture', 'secret' => hash('sha256', self::PATH),
            'options' => ['host' => 'fixture.invalid', 'scheme' => 'https', 'port' => 443],
        ]]);
        Broadcast::purge('contract');
        require base_path('routes/channels.php');

        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $player = User::factory()->create(['role' => 'player']);
        $a = $admin->createToken('fixture')->plainTextToken;
        $p = $player->createToken('fixture')->plainTextToken;
        $cases = [
            [null, 'private-dashboard.events', 401],
            [$a, 'private-dashboard.events', 200],
            [$p, 'private-dashboard.events', 403],
            [$a, 'private-admin.'.$admin->id, 200],
            [$a, 'private-admin.'.$player->id, 403],
            [$p, 'private-admin.'.$player->id, 403],
            [$p, 'private-player.'.$player->id, 200],
            [$a, 'private-player.'.$admin->id, 403],
            [$p, 'private-player.'.$admin->id, 403],
            [$p, 'private-App.Models.User.'.$player->id, 200],
            [$a, 'private-App.Models.User.'.$admin->id, 200],
            [$a, 'private-App.Models.User.'.$player->id, 403],
            [$p, 'private-unknown', 403],
        ];
        foreach ([false, true] as $form) {
            foreach ($cases as $index => [$token, $channel, $expected]) {
                $this->app['auth']->forgetGuards();
                $payload = ['socket_id' => '123.456', 'channel_name' => $channel];
                $headers = ['Accept' => 'application/json'];
                if ($token) {
                    $headers['Authorization'] = 'Bearer '.$token;
                }
                if ($go) {
                    $client = Http::withoutRedirecting()->timeout(6)->withHeaders($headers);
                    $response = ($form ? $client->asForm() : $client)->post('http://write-pilot:8091'.self::PATH, $payload);
                } else {
                    $response = $form ? $this->post(self::PATH, $payload, $headers) : $this->postJson(self::PATH, $payload, $headers);
                }
                $this->assertSame($expected, $response->status(), 'channel case '.$index);
                $data = $response->json();
                $this->assertSame($expected === 200, isset($data['auth']));
                $this->assertArrayNotHasKey('channel_data', $data);
                $this->recordResults('private-'.(int) $form.'-'.$index, ['body' => $data]);
            }
        }
        if ($go) {
            $client = Http::acceptJson()->withoutRedirecting()->withToken($p)->timeout(6);
            foreach (['presence-frontend.players', 'private-player.'.$player->id.'.extra', 'private-player.0'.$player->id] as $channel) {
                $this->assertSame(403, $client->post('http://write-pilot:8091'.self::PATH, [
                    'socket_id' => '123.456', 'channel_name' => $channel,
                ])->status());
            }
            $player->tokens()->delete();
            $this->assertSame(401, $client->post('http://write-pilot:8091'.self::PATH, [
                'socket_id' => '123.456', 'channel_name' => 'private-player.'.$player->id,
            ])->status());
        }
    }
}
