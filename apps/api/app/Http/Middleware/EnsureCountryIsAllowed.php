<?php

namespace App\Http\Middleware;

use App\Exceptions\CountryBlockedException;
use App\Models\Country;
use App\Services\CountryResolutionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsureCountryIsAllowed
{
    public function __construct(
        private readonly CountryResolutionService $countryResolutionService,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $countryCode = $this->countryResolutionService->resolveCountryCode($request);

        if ($countryCode === null) {
            return $next($request);
        }

        $countryId = $this->countryResolutionService->resolveCountryIdByCode($countryCode);

        if ($countryId === null) {
            return $next($request);
        }

        $isRestricted = (bool) Country::query()
            ->whereKey($countryId)
            ->value('is_restricted');

        if (! $isRestricted) {
            return $next($request);
        }

        $incidentId = uniqid('country_blocked_', true);
        $errorCode = 'country_blocked';

        Log::warning('player.geo_blocked.country_restricted', [
            'incident_id' => $incidentId,
            'provider_name' => 'cloudflare',
            'error_code' => $errorCode,
            'country_code' => $countryCode,
            'country_id' => $countryId,
            'route' => $request->path(),
            'method' => $request->method(),
            'user_id' => optional($request->user())->id,
        ]);

        $exception = new CountryBlockedException($incidentId, $countryCode);
        $this->reportToSentry($exception, [
            'incident_id' => $incidentId,
            'error_code' => $errorCode,
            'provider_name' => 'cloudflare',
            'country_code' => $countryCode,
            'country_id' => $countryId,
            'route' => $request->path(),
            'method' => $request->method(),
            'user_id' => optional($request->user())->id,
        ]);

        throw $exception;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function reportToSentry(CountryBlockedException $exception, array $context): void
    {
        if (! app()->bound('sentry')) {
            return;
        }

        $sentry = app('sentry');

        if (! method_exists($sentry, 'withScope') || ! method_exists($sentry, 'captureException')) {
            return;
        }

        $sentry->withScope(function ($scope) use ($context): void {
            if (method_exists($scope, 'setTag')) {
                $scope->setTag('feature', 'geo-blocking');
                $scope->setTag('provider', 'cloudflare');
                $scope->setTag('error_code', 'country_blocked');
            }

            if (method_exists($scope, 'setFingerprint')) {
                $scope->setFingerprint(['geo-blocking', 'cloudflare', 'country_blocked']);
            }

            if (method_exists($scope, 'setContext')) {
                $scope->setContext('geo_blocking_incident', $context);
            }
        });

        $sentry->captureException($exception);
    }
}