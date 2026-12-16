<?php

namespace Tests\Contracts;

use App\Models\Event;
use Illuminate\Support\Facades\DB;

trait FixtureMailbox
{
    private string $mailbox;

    private function createMailbox(): void
    {
        $this->mailbox = sodium_crypto_box_keypair();
        DB::statement('CREATE TABLE contract_mailbox (public_key text NOT NULL)');
        DB::table('contract_mailbox')->insert(['public_key' => base64_encode(sodium_crypto_box_publickey($this->mailbox))]);
    }

    private function openEnvelope(string $encrypted): string
    {
        $code = sodium_crypto_box_seal_open(base64_decode($encrypted, true), $this->mailbox);
        $this->assertTrue(is_string($code) && preg_match('/^[0-9]{6}$/D', $code) === 1);

        return $code;
    }

    private function createAccountMailbox(): void
    {
        $this->createMailbox();
        DB::statement('CREATE TABLE contract_mail (id bigserial PRIMARY KEY, user_id bigint NOT NULL, envelope text NOT NULL)');
        DB::statement('CREATE TABLE account_challenges (user_id bigint PRIMARY KEY, purpose text NOT NULL, address text NOT NULL, code_hash text NOT NULL,
            attempts integer NOT NULL, resend_count integer NOT NULL, window_start bigint NOT NULL, last_sent bigint NOT NULL, expires bigint NOT NULL)');
    }

    private function advance(int $seconds): void
    {
        if (getenv('WRITE_TEST_TARGET') === 'go') {
            DB::update('UPDATE account_challenges SET window_start=window_start-?,last_sent=last_sent-?,expires=expires-?', [$seconds, $seconds, $seconds]);
        } else {
            $this->travel($seconds)->seconds();
        }
    }

    private function accountMailEvents(): array
    {
        $incidents = [];

        return Event::orderBy('id')->get()->map(function ($event) use (&$incidents) {
            $data = $event->only(['user_id', 'source', 'event_type', 'event_details', 'provider_name', 'incident_id']);
            if ($event->source === 'email_provider_service') {
                $this->assertTrue(is_string($event->incident_id) && str_starts_with($event->incident_id, 'email_verification_'));
                $this->assertSame($event->incident_id, $data['event_details']['incident_id']);
                $incidents[$event->incident_id] ??= count($incidents);
                $data['incident_id'] = $data['event_details']['incident_id'] = $incidents[$event->incident_id];
            }

            return $data;
        })->all();
    }

    private function orderedIntents(): array
    {
        // A rolled-back insert still advances the PostgreSQL sequence.
        // Match every delivery to its committed event in the ordered audit above.
        $positions = array_flip(Event::orderBy('id')->pluck('id')->all());

        return array_map(function ($intent) use ($positions) {
            [$id, $kind] = $intent;
            $this->assertArrayHasKey($id, $positions);

            return [$positions[$id], $kind];
        }, $this->deliveryIntents());
    }
}
