<?php

namespace Tests\Contracts;

use App\Models\User;
use App\Settings\MailSenderSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class AdminMailSenderWriteTest extends AdminReferenceWriteCase
{
    public function test_sender_defaults_normalization_and_validation_without_delivery(): void
    {
        Mail::fake();
        config(['mail.from.name' => 'Fixture', 'mail.from.address' => 'fallback@example.test']);
        DB::table('settings')->where('group', 'mail_sender')->delete();
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $token = $admin->createToken('fixture')->plainTextToken;
        $player = User::factory()->create(['role' => 'player'])->createToken('fixture')->plainTextToken;
        $sender = ['domain' => ' Mail.Example.test ', 'local_part' => ' NEWS+Feed ', 'display_name' => ' News '];
        foreach ([
            [null, 'GET', [], 401],
            [$player, 'PUT', $sender, 403],
            [$token, 'GET', [], 200],
            [$token, 'PUT', ['domain' => 'bad'] + $sender, 422],
            [$token, 'PUT', ['local_part' => 'not valid'] + $sender, 422],
            [$token, 'PUT', $sender, 200],
            [$token, 'GET', [], 200],
            [$token, 'PUT', ['domain' => 'example.test', 'local_part' => 'support'], 200],
        ] as $step => [$credential, $method, $input, $status]) {
            $this->app->forgetInstance(MailSenderSettings::class);
            $body = $this->adminRequest($credential, $method, 'settings/email-sender', $input, $status);
            $state = DB::table('settings')->where('group', 'mail_sender')->orderBy('name')
                ->get(['name', 'payload', 'locked'])->map(fn ($row) => [$row->name, json_decode($row->payload, true, flags: JSON_THROW_ON_ERROR), $row->locked])->all();
            $this->assertCount($step < 2 ? 0 : 3, $state);
            if ($step === 2) {
                $this->assertSame('no-reply@example.com', $body['data']['from_address']);
            }
            if ($step === 6) {
                $this->assertSame('news+feed@mail.example.test', $body['data']['from_address']);
            }
            $this->recordResults('sender-'.$step, compact('body', 'state'));
        }
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }
}
