<?php

namespace Tests\Contracts;

use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class AdminSettingsWriteTest extends WriteContractCase
{
    public function test_admin_branding_and_registration_edits_preserve_audit_and_delivery_intents(): void
    {
        $this->fakeDeliveries();
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $token = $admin->createToken('fixture')->plainTextToken;
        $player = User::factory()->create(['role' => 'player'])->createToken('fixture')->plainTextToken;
        $cases = [
            [$player, 'security', ['registration_flow' => 'phone'], 403],
            [$token, 'general', ['name' => 'Ignored', 'horizontal_logo_url' => ' https://cdn.example.test/logo.png ', 'square_logo_url' => '  '], 200],
            [$token, 'general', ['horizontal_logo_url' => str_repeat('x', 2049)], 422],
            [$token, 'general', ['square_logo_url' => 'https://cdn.example.test/square.png'], 200],
            [$token, 'security', ['registration_flow' => 'username'], 422],
            [$token, 'security', ['registration_flow' => 'phone', 'require_player_email_verification' => true], 200],
            [$token, 'security', ['registration_flow' => 'email'], 200],
        ];
        foreach ($cases as $step => [$credential, $group, $input, $status]) {
            $uri = '/api/admin/settings/'.$group;
            $this->app['auth']->forgetGuards();
            $response = getenv('WRITE_TEST_TARGET') === 'go'
                ? Http::acceptJson()->withoutRedirecting()->timeout(6)->withToken($credential)->put('http://write-pilot:8091'.$uri, $input)
                : $this->withToken($credential)->putJson($uri, $input);
            $this->assertSame($status, $response->status(), $uri);
            DB::purge('pgsql');
            $body = $response->json();
            $state = DB::table('settings')->whereIn('group', ['general', 'security'])
                ->whereIn('name', ['name', 'horizontal_logo_url', 'square_logo_url', 'registration_flow', 'require_player_email_verification'])
                ->orderBy('group')->orderBy('name')->get(['group', 'name', 'payload', 'locked'])
                ->map(fn ($row) => [$row->group, $row->name, json_decode($row->payload, true, flags: JSON_THROW_ON_ERROR), $row->locked])->all();
            $audit = Event::orderBy('id')->get()->map(fn ($event) => $event->only(['user_id', 'source', 'event_type', 'event_details']))->all();
            $deliveries = $this->deliveryIntents();
            $this->assertCount(2 * count($audit), $deliveries);
            $this->recordResults('settings-'.$step, compact('status', 'body', 'state', 'audit', 'deliveries'));
        }
        $this->assertCount(2, $audit);
        $this->assertSame($admin->id, $audit[1]['user_id']);
        $this->assertSame('phone', $audit[1]['event_details']['previous_registration_flow']);
        $this->assertTrue($audit[1]['event_details']['require_player_email_verification']);
    }
}
