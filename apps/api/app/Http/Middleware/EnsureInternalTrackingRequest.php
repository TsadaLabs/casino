<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class EnsureInternalTrackingRequest
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $configuredToken = (string) config('services.frontend_tracking.internal_token', '');

        if ($configuredToken === '') {
            if (app()->environment(['local', 'testing'])) {
                return $next($request);
            }

            $incidentId = (string) Str::uuid();

            Log::error('frontend_tracking.bootstrap.guard_not_configured', [
                'incident_id' => $incidentId,
                'provider_name' => 'frontend-tracking',
                'error_code' => 'internal_token_not_configured',
                'path' => $request->path(),
            ]);

            return $this->forbiddenResponse($incidentId);
        }

        $requestToken = (string) $request->header('X-Internal-Token', '');

        if ($requestToken === '' || ! hash_equals($configuredToken, $requestToken)) {
            $incidentId = (string) Str::uuid();

            Log::warning('frontend_tracking.bootstrap.guard_forbidden', [
                'incident_id' => $incidentId,
                'provider_name' => 'frontend-tracking',
                'error_code' => 'invalid_internal_token',
                'path' => $request->path(),
                'ip' => $request->ip(),
            ]);

            return $this->forbiddenResponse($incidentId);
        }

        return $next($request);
    }

    private function forbiddenResponse(string $incidentId): JsonResponse
    {
        return response()->json([
            'message' => 'Forbidden.',
            'error_code' => 'forbidden_internal_request',
            'error_id' => $incidentId,
        ], 403);
    }
}
