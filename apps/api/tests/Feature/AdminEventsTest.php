<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class AdminEventsTest extends CatalogTestCase
{
    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create([
            'role' => 'admin', 'email_verified_at' => now(),
        ]);

        $this->withToken($admin->createToken('fixture')->plainTextToken);

        return $admin;
    }

    public function test_guest_cannot_access_admin_events_endpoint(): void
    {
        $response = $this->getJson('/api/admin/events');

        $response->assertUnauthorized();
    }

    public function test_non_admin_user_cannot_access_admin_events_endpoint(): void
    {
        $user = User::factory()->create([
            'role' => 'player',
        ]);

        $this->withToken($user->createToken('fixture')->plainTextToken);

        $response = $this->getJson('/api/admin/events');

        $response->assertForbidden();
    }

    public function test_admin_can_list_events_with_cursor_pagination(): void
    {
        $this->actingAsAdmin();

        Event::query()->create([
            'event_type' => 'auth.admin.login',
            'event_details' => ['email' => 'admin1@example.com'],
            'timestamp' => now()->subMinutes(3),
            'source' => 'admin.auth',
        ]);

        Event::query()->create([
            'event_type' => 'auth.admin.registered',
            'event_details' => ['email' => 'admin2@example.com'],
            'timestamp' => now()->subMinutes(2),
            'source' => 'admin.auth',
        ]);

        Event::query()->create([
            'event_type' => 'ledger.entry.created',
            'event_details' => ['amount' => 100],
            'timestamp' => now()->subMinute(),
            'source' => 'ledger',
        ]);

        $response = $this->getJson('/api/admin/events?per_page=2');

        $response->assertOk();
        $response->assertJsonCount(2, 'data');
        $response->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'event_id',
                    'event_type',
                    'user_id',
                    'timestamp',
                    'event_details',
                    'incident_id',
                    'error_code',
                    'provider_name',
                    'source',
                    'created_at',
                    'updated_at',
                ],
            ],
            'links' => ['first', 'last', 'prev', 'next'],
            'meta' => ['path', 'per_page', 'next_cursor', 'prev_cursor'],
        ]);
    }

    public function test_admin_event_cursor_and_search_are_stable_across_timestamp_ties(): void
    {
        $this->actingAsAdmin();
        $time = now()->startOfSecond();
        foreach (['alpha', 'beta'] as $name) {
            Event::create(['event_type' => 'fixture.'.$name, 'timestamp' => $time, 'incident_id' => 'fixture-'.$name, 'source' => 'fixture']);
        }
        $url = '/api/admin/events?per_page=1';
        $first = $this->getJson($url)->assertOk()->assertJsonPath('data.0.event_type', 'fixture.beta');
        $next = $this->getJson($url.'&cursor='.$first->json('meta.next_cursor'))->assertOk()->assertJsonPath('data.0.event_type', 'fixture.alpha');
        $this->getJson($url.'&cursor='.$next->json('meta.prev_cursor'))->assertOk()->assertJsonPath('data.0.event_type', 'fixture.beta');
        $this->getJson($url.'&search=FIXTURE-alpha&from=2000-01-01&to=2099-01-01')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($url.'&user_id=999999')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($url.'&from=invalid')->assertUnprocessable();
    }

    public function test_admin_can_filter_events_by_event_type_and_user_id(): void
    {
        $this->actingAsAdmin();

        $player = User::factory()->create([
            'role' => 'player',
        ]);

        Event::query()->create([
            'event_type' => 'wallet.deposit',
            'user_id' => $player->id,
            'event_details' => ['amount' => 500],
            'timestamp' => now()->subMinute(),
            'source' => 'payments',
        ]);

        Event::query()->create([
            'event_type' => 'wallet.withdrawal',
            'user_id' => $player->id,
            'event_details' => ['amount' => 200],
            'timestamp' => now(),
            'source' => 'payments',
        ]);

        $response = $this->getJson(sprintf('/api/admin/events?event_type=%s&user_id=%d', 'wallet.deposit', $player->id));

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.event_type', 'wallet.deposit');
        $response->assertJsonPath('data.0.user_id', $player->id);
    }

    public function test_admin_can_list_known_and_recorded_event_types(): void
    {
        $this->actingAsAdmin();

        Event::query()->create([
            'event_type' => 'custom.flow.triggered',
            'event_details' => ['source' => 'test'],
            'timestamp' => now(),
            'source' => 'tests',
        ]);

        $response = $this->getJson('/api/admin/events/types');

        $response->assertOk();
        $response->assertJsonStructure([
            'data' => [
                '*' => ['event_type'],
            ],
        ]);
        $response->assertJsonFragment(['event_type' => 'custom.flow.triggered']);
        $response->assertJsonFragment(['event_type' => 'ledger.entry.created']);
    }
}
