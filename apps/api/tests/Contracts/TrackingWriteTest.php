<?php

namespace Tests\Contracts;

use App\Models\Event;
use App\Models\FrontendSession;
use App\Models\Visitor;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\InternalFrontendTrackingBootstrapTest;

class TrackingWriteTest extends InternalFrontendTrackingBootstrapTest
{
    use CommittedFixtures;

    private int $step = 0;

    private array $identifiers = [];

    protected function setUp(): void
    {
        parent::setUp();
        DB::statement('CREATE TABLE contract_tracking_guard (digest text NOT NULL)');
        DB::statement('CREATE TABLE event_deliveries (event_id bigint REFERENCES events(id), kind text NOT NULL, PRIMARY KEY(event_id,kind))');
    }

    // Reuse every original tracking assertion and compare committed state.
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null): TestResponse
    {
        $this->assertSame('POST', $method);
        $this->assertSame('/api/internal/frontend-tracking/bootstrap', $uri);
        $input = json_decode($content, true, flags: JSON_THROW_ON_ERROR);
        foreach (['visitorId', 'sessionId'] as $name) {
            if (Str::isUuid($input[$name] ?? null)) {
                $this->identifiers[$input[$name]] ??= 'id-'.count($this->identifiers);
            }
        }

        if (getenv('WRITE_TEST_TARGET') === 'go') {
            if ($this->step === 0) {
                $configured = config('services.frontend_tracking.internal_token');
                $this->assertNotEmpty($configured);
                DB::table('contract_tracking_guard')->insert(['digest' => hash('sha256', $configured)]);
            }
            $result = Http::acceptJson()->withoutRedirecting()->timeout(6)
                ->withHeader('X-Internal-Token', $server['HTTP_X_INTERNAL_TOKEN'] ?? '')
                ->post('http://write-pilot:8091'.$uri, $input);
            $response = TestResponse::fromBaseResponse(new Response($result->body(), $result->status(), $result->headers()));
        } else {
            $response = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        }
        DB::purge('pgsql');
        $body = $response->json();
        if (isset($body['error_id'])) {
            $this->assertTrue(Str::isUuid($body['error_id']));
            $body['error_id'] = '<uuid>';
        }
        $status = $response->status();
        $visitors = Visitor::orderBy('id')->get()->makeHidden(['created_at', 'updated_at', 'first_seen_at', 'last_seen_at'])->toArray();
        $sessions = FrontendSession::orderBy('id')->get()->makeHidden(['created_at', 'updated_at', 'started_at', 'last_activity_at'])->toArray();
        $audit = Event::orderBy('id')->get()->map(fn ($event) => $event->only(['event_type', 'event_details', 'user_id', 'source', 'provider_name']))->all();
        $evidence = compact('status', 'body', 'visitors', 'sessions', 'audit');
        array_walk_recursive($evidence, function (&$value): void {
            if (is_string($value)) {
                $value = $this->identifiers[$value] ?? $value;
            }
        });
        $this->recordResults($this->name().'-'.$this->step++, $evidence);

        return $response;
    }
}
