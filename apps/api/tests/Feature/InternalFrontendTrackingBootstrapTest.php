<?php

namespace Tests\Feature;

use App\Models\FrontendSession;
use App\Models\Visitor;
use App\Support\Events\EventType;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class InternalFrontendTrackingBootstrapTest extends TestCase
{
    use RefreshAllDatabases;

    public function test_bootstrap_creates_visitor_and_session_when_internal_token_is_valid(): void
    {
        config(['services.frontend_tracking.internal_token' => 'frontend-internal-secret']);

        $payload = $this->makePayload();

        $response = $this
            ->withHeader('X-Internal-Token', 'frontend-internal-secret')
            ->postJson('/api/internal/frontend-tracking/bootstrap', $payload);

        $response->assertOk();
        $response->assertJsonPath('ok', true);
        $response->assertJsonPath('visitorId', $payload['visitorId']);
        $response->assertJsonPath('sessionId', $payload['sessionId']);
        $response->assertJsonPath('visitorCreated', true);
        $response->assertJsonPath('sessionCreated', true);

        $this->assertDatabaseHas('visitors', [
            'visitor_id' => $payload['visitorId'],
        ]);

        $this->assertDatabaseHas('frontend_sessions', [
            'session_id' => $payload['sessionId'],
            'entry_path' => '/casino',
            'utm_source' => 'google',
            'is_first_session_for_visitor' => true,
        ]);

        $this->assertDatabaseHas('events', [
            'event_type' => EventType::FRONTEND_TRACKING_BOOTSTRAPPED,
            'provider_name' => 'frontend-tracking',
            'source' => 'frontend_tracking_bootstrap_controller',
        ]);
    }

    public function test_bootstrap_rejects_request_when_internal_token_is_invalid(): void
    {
        config(['services.frontend_tracking.internal_token' => 'frontend-internal-secret']);

        $response = $this
            ->withHeader('X-Internal-Token', 'wrong-token')
            ->postJson('/api/internal/frontend-tracking/bootstrap', $this->makePayload());

        $response->assertForbidden();
        $response->assertJsonPath('error_code', 'forbidden_internal_request');
    }

    public function test_bootstrap_returns_validation_error_for_invalid_payload(): void
    {
        config(['services.frontend_tracking.internal_token' => 'frontend-internal-secret']);

        $response = $this
            ->withHeader('X-Internal-Token', 'frontend-internal-secret')
            ->postJson('/api/internal/frontend-tracking/bootstrap', [
                'visitorId' => 'invalid',
                'sessionId' => 'invalid',
                'attribution' => $this->emptyAttribution(),
            ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors([
            'visitorId',
            'sessionId',
        ]);
    }

    public function test_bootstrap_reuses_existing_visitor_and_creates_second_session_with_first_session_flag_false(): void
    {
        config(['services.frontend_tracking.internal_token' => 'frontend-internal-secret']);

        $visitorId = (string) Str::uuid();

        $firstPayload = $this->makePayload([
            'visitorId' => $visitorId,
            'sessionId' => (string) Str::uuid(),
        ]);

        $secondPayload = $this->makePayload([
            'visitorId' => $visitorId,
            'sessionId' => (string) Str::uuid(),
            'path' => '/slots',
        ]);

        $this->withHeader('X-Internal-Token', 'frontend-internal-secret')
            ->postJson('/api/internal/frontend-tracking/bootstrap', $firstPayload)
            ->assertOk();

        $secondResponse = $this->withHeader('X-Internal-Token', 'frontend-internal-secret')
            ->postJson('/api/internal/frontend-tracking/bootstrap', $secondPayload);

        $secondResponse->assertOk();
        $secondResponse->assertJsonPath('visitorCreated', false);
        $secondResponse->assertJsonPath('sessionCreated', true);

        $this->assertSame(1, Visitor::query()->where('visitor_id', $visitorId)->count());

        $this->assertDatabaseHas('frontend_sessions', [
            'session_id' => $secondPayload['sessionId'],
            'is_first_session_for_visitor' => false,
        ]);
    }

    public function test_bootstrap_is_idempotent_for_existing_session_and_keeps_entry_data_unchanged(): void
    {
        config(['services.frontend_tracking.internal_token' => 'frontend-internal-secret']);

        $payload = $this->makePayload();

        $this->withHeader('X-Internal-Token', 'frontend-internal-secret')
            ->postJson('/api/internal/frontend-tracking/bootstrap', $payload)
            ->assertOk();

        $session = FrontendSession::query()->where('session_id', $payload['sessionId'])->firstOrFail();
        $startedAt = $session->started_at;
        $originalPath = $session->entry_path;
        $originalUtmSource = $session->utm_source;

        $repeatPayload = $this->makePayload([
            'visitorId' => $payload['visitorId'],
            'sessionId' => $payload['sessionId'],
            'path' => '/overwritten-path',
            'attribution' => [
                ...$this->emptyAttribution(),
                'utmSource' => 'overwritten-source',
            ],
        ]);

        $response = $this->withHeader('X-Internal-Token', 'frontend-internal-secret')
            ->postJson('/api/internal/frontend-tracking/bootstrap', $repeatPayload);

        $response->assertOk();
        $response->assertJsonPath('visitorCreated', false);
        $response->assertJsonPath('sessionCreated', false);

        $session->refresh();

        $this->assertSame($originalPath, $session->entry_path);
        $this->assertSame($originalUtmSource, $session->utm_source);
        $this->assertSame($startedAt?->toIso8601String(), $session->started_at?->toIso8601String());
    }

    public function test_bootstrap_returns_conflict_when_session_belongs_to_another_visitor(): void
    {
        config(['services.frontend_tracking.internal_token' => 'frontend-internal-secret']);

        $sessionId = (string) Str::uuid();

        $firstPayload = $this->makePayload([
            'visitorId' => (string) Str::uuid(),
            'sessionId' => $sessionId,
        ]);

        $this->withHeader('X-Internal-Token', 'frontend-internal-secret')
            ->postJson('/api/internal/frontend-tracking/bootstrap', $firstPayload)
            ->assertOk();

        $secondPayload = $this->makePayload([
            'visitorId' => (string) Str::uuid(),
            'sessionId' => $sessionId,
        ]);

        $response = $this->withHeader('X-Internal-Token', 'frontend-internal-secret')
            ->postJson('/api/internal/frontend-tracking/bootstrap', $secondPayload);

        $response->assertStatus(409);
        $response->assertJsonPath('error_code', 'session_visitor_mismatch');

        $this->assertSame(1, FrontendSession::query()->where('session_id', $sessionId)->count());
    }

    public function test_bootstrap_accepts_nullable_fields_and_stores_nulls(): void
    {
        config(['services.frontend_tracking.internal_token' => 'frontend-internal-secret']);

        $payload = $this->makePayload([
            'fullUrl' => null,
            'path' => null,
            'query' => null,
            'referrer' => null,
            'userAgent' => null,
            'acceptLanguage' => null,
            'ip' => null,
            'country' => null,
            'cfRay' => null,
            'attribution' => $this->emptyAttribution(),
        ]);

        $response = $this->withHeader('X-Internal-Token', 'frontend-internal-secret')
            ->postJson('/api/internal/frontend-tracking/bootstrap', $payload);

        $response->assertOk();

        $this->assertDatabaseHas('frontend_sessions', [
            'session_id' => $payload['sessionId'],
            'entry_url' => null,
            'entry_path' => null,
            'entry_referrer' => null,
            'entry_user_agent' => null,
            'entry_accept_language' => null,
            'entry_ip' => null,
            'entry_country' => null,
            'entry_cf_ray' => null,
            'utm_source' => null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function makePayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'visitorId' => (string) Str::uuid(),
            'sessionId' => (string) Str::uuid(),
            'isNewVisitor' => true,
            'isNewSession' => true,
            'fullUrl' => 'https://app.tsadabet.com/casino?utm_source=google&gclid=test-gclid',
            'path' => '/casino',
            'query' => [
                'utm_source' => 'google',
                'gclid' => 'test-gclid',
            ],
            'attribution' => [
                ...$this->emptyAttribution(),
                'utmSource' => 'google',
                'utmMedium' => 'cpc',
                'utmCampaign' => 'launch',
                'gclid' => 'test-gclid',
            ],
            'referrer' => 'https://google.com',
            'userAgent' => 'Mozilla/5.0',
            'acceptLanguage' => 'en-US',
            'ip' => '203.0.113.10',
            'country' => 'US',
            'cfRay' => 'abcd1234',
            'userId' => null,
        ], $overrides);
    }

    /**
     * @return array<string, null>
     */
    private function emptyAttribution(): array
    {
        return [
            'utmSource' => null,
            'utmMedium' => null,
            'utmCampaign' => null,
            'utmContent' => null,
            'utmTerm' => null,
            'gclid' => null,
            'fbclid' => null,
            'ttclid' => null,
            'msclkid' => null,
            'affiliateCode' => null,
            'promoCode' => null,
        ];
    }
}
