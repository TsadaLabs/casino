<?php

namespace Tests\Traits;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use stdClass;

trait ReadContracts
{
    use RefreshAllDatabases {
        beginDatabaseTransaction as private beginLaravelTransaction;
    }

    private function target(): string
    {
        return getenv('CATALOG_TEST_TARGET') ?: 'laravel';
    }

    protected function beforeRefreshingDatabase(): void
    {
        if ($this->target() === 'laravel') {
            return;
        }

        if (! in_array($this->target(), ['go', 'both'], true) || ! app()->environment('testing')) {
            throw new RuntimeException('Invalid catalog test target or environment.');
        }

        foreach (['pgsql' => 'tsada_test', 'slotegrator' => 'tsada_test_slotegrator'] as $name => $database) {
            $connection = $this->app['db']->connection($name);
            if ($connection->getConfig('host') !== 'postgres-test' || $connection->getDatabaseName() !== $database) {
                throw new RuntimeException('Catalog tests require both isolated test databases.');
            }
        }

        RefreshDatabaseState::$migrated = false;
    }

    public function beginDatabaseTransaction(): void
    {
        if ($this->target() === 'laravel') {
            $this->beginLaravelTransaction();

            return;
        }

        // A separate HTTP server cannot see uncommitted factory rows.
        // Force a fresh guarded migration before the next test instead.
        RefreshDatabaseState::$migrated = false;
    }

    // Intercept the shared Laravel transport so a new helper cannot silently
    // invoke the PHP kernel during a Go-only run.
    protected function contractRead($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null): TestResponse
    {
        if ($this->target() === 'laravel') {
            return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        }

        $private = preg_match('~^/api/(?:'
            .'admin/(?:me|currency-routes|providers/cpay/currencies'
            .'|providers/(?:gamingdbx/(?:games|studios)|slotegrator/(?:games|tags))'
            .'|providers/(?:gamingdbx/sync-runs|slotegrator/(?:(?:tags/)?sync-runs|catalog-link-runs))(?:/[0-9]+)?'
            .'|(?:bonuses|bets|transactions|withdrawal-requests)(?:/[0-9]+)?|events(?:/types)?|tags|user-tags'
            .'|players(?:/[0-9]+(?:/(?:tags|bonuses|wallets(?:/[0-9]+/ledger-entries)?))?)?'
            .'|rule-tag-outcomes|rule-executions|rules(?:/[0-9]+)?|banner-placements(?:/[0-9]+(?:/banners)?)?'
            .'|settings/(?:exchange-rates|general|security|withdrawals|footer)|(?:countries|languages|currencies|categories|publishers|games|ranks|banners|providers)(?:/[0-9]+)?)'
            .'|player/(?:currencies|bonuses|bets(?:/[0-9]+)?|payments|transactions|(?:deposit|withdrawal)-requests(?:/[0-9]+)?'
            .'|wallets(?:/[0-9]+/(?:balance|statement|payment-options))?)'
            .')(?:[?]|$)~D', $uri) === 1;
        if ($method !== 'GET' || (! $private && ! str_starts_with($uri, '/api/public/'))
            || $parameters || $cookies || $files || ! in_array($content, [null, '[]'], true)) {
            throw new RuntimeException('Only registered contract reads without a body are supported.');
        }

        // Laravel encodes an empty array even for GET. Never forward its
        // synthetic Content-Length on the bodyless request to Go.
        $response = Http::withoutRedirecting()->timeout(10)->withHeaders(array_filter([
            'Host' => parse_url(config('app.url'), PHP_URL_HOST),
            'Accept' => $server['HTTP_ACCEPT'] ?? 'application/json',
            'Authorization' => $private ? ($server['HTTP_AUTHORIZATION'] ?? null) : null,
            'CF-IPCountry' => $server['HTTP_CF_IPCOUNTRY'] ?? null,
        ], static fn ($value) => $value !== null))->get('http://api-go-test:8080'.$uri);

        $this->assertSame('application/json', $response->header('Content-Type'));
        $go = TestResponse::fromBaseResponse(new Response($response->body(), $response->status(), $response->headers()));
        if ($this->target() === 'both') {
            $laravel = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
            $this->assertSame($laravel->headers->get('Content-Type'), $go->headers->get('Content-Type'), $uri);
            $this->assertSame($laravel->status(), $go->status(), $uri);
            $expected = $this->canonicalJson($laravel, $uri);
            $actual = $this->canonicalJson($go, $uri);
            if ($private) {
                $this->assertSame(hash('sha256', $expected), hash('sha256', $actual), $uri);
            } else {
                $this->assertSame($expected, $actual, $uri);
            }
        }

        return $go;
    }

    // Ignore object key order. Keep list order, JSON types and absent keys significant.
    private function canonicalJson(TestResponse $response, string $uri): string
    {
        $sort = function (mixed $value) use (&$sort): mixed {
            if ($value instanceof stdClass) {
                $fields = (array) $value;
                ksort($fields);

                return (object) array_map($sort, $fields);
            }

            return is_array($value) ? array_map($sort, $value) : $value;
        };

        $decoded = json_decode($response->getContent(), false, flags: JSON_THROW_ON_ERROR);

        if ($uri === '/api/public/country-access' && ($decoded->data->is_allowed ?? null) === false) {
            // Generated for each independent refusal. Never normalize allowed or missing IDs.
            $this->assertMatchesRegularExpression('/^country_access_blocked_[a-f0-9.]{20,40}$/D', $decoded->data->incident_id);
            $decoded->data->incident_id = 'country_access_blocked_<generated>';
        }

        if (str_starts_with($uri, '/api/player/') && $response->status() === 451) {
            $this->assertMatchesRegularExpression('/^country_blocked_[a-f0-9.]{20,40}$/D', $decoded->incident_id);
            $decoded->incident_id = 'country_blocked_<generated>';
        }

        return json_encode($sort($decoded), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_PRETTY_PRINT);
    }
}
