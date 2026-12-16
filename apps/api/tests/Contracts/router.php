<?php

// Only started by test-safe.sh in a disposable PHP server. Keep Laravel's
// maintenance lock and CORS middleware outside the per-route switch.
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

if (PHP_SAPI !== 'cli-server' || getenv('APP_ENV') !== 'testing'
    || getenv('DB_HOST') !== 'postgres-test' || getenv('DB_DATABASE') !== 'tsada_test'
    || getenv('SLOTEGRATOR_DB_HOST') !== 'postgres-test' || getenv('SLOTEGRATOR_DB_DATABASE') !== 'tsada_test_slotegrator') {
    http_response_code(503);
    exit;
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';

class TestCatalogRouting
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->route()->uri() === 'api/public/games' && is_file('/tmp/catalog-control/rollback-games')) {
            $response = $next($request);
            $response->headers->set('X-Test-Backend', 'laravel');

            return $response;
        }

        $headers = ['Accept' => 'application/json', 'Host' => $request->getHttpHost()];
        if ($request->hasHeader('CF-IPCountry')) {
            $headers['CF-IPCountry'] = $request->header('CF-IPCountry');
        }

        $result = Http::withoutRedirecting()->timeout(6)->withHeaders($headers)
            ->get('http://api-go-test:8080'.$request->getRequestUri());

        return response($result->body(), $result->status(), [
            'X-Test-Backend' => 'go',
            'Content-Type' => $result->header('Content-Type'),
            'Cache-Control' => $result->header('Cache-Control') ?: 'no-cache, private',
        ]);
    }
}

$request = Request::capture();
if (! in_array($request->method(), ['GET', 'OPTIONS'], true) || ! $request->is('api/public/*')) {
    http_response_code(404);
    exit;
}
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
config(['updates.managed' => true, 'updates.directory' => '/tmp/catalog-control']);
$app['router']->pushMiddlewareToGroup('api', TestCatalogRouting::class);
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
