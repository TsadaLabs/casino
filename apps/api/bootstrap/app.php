<?php

use App\Exceptions\CountryBlockedException;
use App\Http\Middleware\EnsureCountryIsAllowed;
use App\Http\Middleware\EnsureInternalTrackingRequest;
use App\Http\Middleware\UpdateMaintenance;
use App\Settings\GeneralSettings;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(UpdateMaintenance::class);

        $middleware->alias([
            'geo-block' => EnsureCountryIsAllowed::class,
            'internal-tracking' => EnsureInternalTrackingRequest::class,
        ]);

        $middleware->redirectGuestsTo(function (Request $request) {
            return $request->is('api/*') ? null : '/';
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (CountryBlockedException $exception): \Illuminate\Http\JsonResponse {
            $generalSettings = app(GeneralSettings::class);

            return response()->json([
                'error_code' => $exception->errorCode(),
                'error_description' => $exception->userMessage(),
                'incident_id' => $exception->incidentId(),
                'country_code' => $exception->countryCode(),
                'branding' => [
                    'name' => $generalSettings->name,
                    'square_logo_url' => $generalSettings->square_logo_url,
                ],
            ], $exception->httpStatus());
        });

        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            return response()->json([
                'message' => $exception->getMessage() ?: 'Unauthenticated.',
            ], 401);
        });
    })->create();
