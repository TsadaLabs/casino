<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Services\FrontendTracking\FrontendTrackingBootstrapService;
use App\Support\Events\EventRecorder;
use App\Support\Events\EventType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class FrontendTrackingBootstrapController extends Controller
{
    public function store(
        Request $request,
        EventRecorder $eventRecorder,
        FrontendTrackingBootstrapService $bootstrapService,
    ): JsonResponse
    {
        $incidentId = (string) Str::uuid();

        $validator = Validator::make($request->all(), [
            'visitorId' => ['required', 'uuid'],
            'sessionId' => ['required', 'uuid'],
            'isNewVisitor' => ['sometimes', 'boolean'],
            'isNewSession' => ['sometimes', 'boolean'],
            'fullUrl' => ['nullable', 'string', 'max:4096'],
            'path' => ['nullable', 'string', 'max:2048'],
            'query' => ['nullable', 'array'],
            'attribution' => ['required', 'array'],
            'attribution.utmSource' => ['present', 'nullable', 'string', 'max:255'],
            'attribution.utmMedium' => ['present', 'nullable', 'string', 'max:255'],
            'attribution.utmCampaign' => ['present', 'nullable', 'string', 'max:255'],
            'attribution.utmContent' => ['present', 'nullable', 'string', 'max:255'],
            'attribution.utmTerm' => ['present', 'nullable', 'string', 'max:255'],
            'attribution.gclid' => ['present', 'nullable', 'string', 'max:255'],
            'attribution.fbclid' => ['present', 'nullable', 'string', 'max:255'],
            'attribution.ttclid' => ['present', 'nullable', 'string', 'max:255'],
            'attribution.msclkid' => ['present', 'nullable', 'string', 'max:255'],
            'attribution.affiliateCode' => ['present', 'nullable', 'string', 'max:255'],
            'attribution.promoCode' => ['present', 'nullable', 'string', 'max:255'],
            'referrer' => ['nullable', 'string', 'max:4096'],
            'userAgent' => ['nullable', 'string', 'max:1024'],
            'acceptLanguage' => ['nullable', 'string', 'max:255'],
            'ip' => ['nullable', 'string', 'max:64'],
            'country' => ['nullable', 'string', 'size:2'],
            'cfRay' => ['nullable', 'string', 'max:128'],
            'userId' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        if ($validator->fails()) {
            Log::warning('frontend_tracking.bootstrap.validation_failed', [
                'incident_id' => $incidentId,
                'provider_name' => 'frontend-tracking',
                'error_code' => 'validation_failed',
                'validation_keys' => array_keys($validator->errors()->toArray()),
            ]);

            throw new ValidationException($validator);
        }

        $validated = $validator->validated();
        $attribution = is_array($validated['attribution'] ?? null) ? $validated['attribution'] : [];
        $attributionKeys = array_values(array_filter(array_keys($attribution), static function (string $key) use ($attribution): bool {
            $value = $attribution[$key] ?? null;

            return is_string($value) && $value !== '';
        }));

        try {
            $bootstrapResult = $bootstrapService->bootstrap($validated);

            $eventRecorder->record(EventType::FRONTEND_TRACKING_BOOTSTRAPPED, [
                'user_id' => isset($validated['userId']) ? (int) $validated['userId'] : null,
                'incident_id' => $incidentId,
                'provider_name' => 'frontend-tracking',
                'source' => 'frontend_tracking_bootstrap_controller',
                'event_details' => [
                    'visitor_id' => (string) $validated['visitorId'],
                    'session_id' => (string) $validated['sessionId'],
                    'visitor_created' => (bool) Arr::get($bootstrapResult, 'visitorCreated', false),
                    'session_created' => (bool) Arr::get($bootstrapResult, 'sessionCreated', false),
                    'full_url' => $validated['fullUrl'] ?? null,
                    'path' => $validated['path'] ?? null,
                    'query' => $validated['query'] ?? null,
                    'attribution' => $attribution,
                    'referrer' => $validated['referrer'] ?? null,
                    'user_agent' => $validated['userAgent'] ?? null,
                    'accept_language' => $validated['acceptLanguage'] ?? null,
                    'ip' => $validated['ip'] ?? null,
                    'country' => $validated['country'] ?? null,
                    'cf_ray' => $validated['cfRay'] ?? null,
                ],
            ]);

            Log::info('frontend_tracking.bootstrap.stored', [
                'incident_id' => $incidentId,
                'provider_name' => 'frontend-tracking',
                'error_code' => null,
                'visitor_id' => (string) $validated['visitorId'],
                'session_id' => (string) $validated['sessionId'],
                'visitor_created' => (bool) Arr::get($bootstrapResult, 'visitorCreated', false),
                'session_created' => (bool) Arr::get($bootstrapResult, 'sessionCreated', false),
                'attribution_keys' => $attributionKeys,
                'country' => $validated['country'] ?? null,
                'user_id' => $validated['userId'] ?? null,
            ]);

            return response()->json([
                'ok' => true,
                'visitorId' => (string) $validated['visitorId'],
                'sessionId' => (string) $validated['sessionId'],
                'visitorCreated' => (bool) Arr::get($bootstrapResult, 'visitorCreated', false),
                'sessionCreated' => (bool) Arr::get($bootstrapResult, 'sessionCreated', false),
            ]);
        } catch (ConflictHttpException $exception) {
            Log::warning('frontend_tracking.bootstrap.session_visitor_mismatch', [
                'incident_id' => $incidentId,
                'provider_name' => 'frontend-tracking',
                'error_code' => 'session_visitor_mismatch',
                'visitor_id' => $validated['visitorId'] ?? null,
                'session_id' => $validated['sessionId'] ?? null,
            ]);

            return response()->json([
                'message' => 'Session is already linked to another visitor.',
                'error_code' => 'session_visitor_mismatch',
                'error_id' => $incidentId,
            ], 409);
        } catch (Throwable $exception) {
            Log::error('frontend_tracking.bootstrap.store_failed', [
                'incident_id' => $incidentId,
                'provider_name' => 'frontend-tracking',
                'error_code' => 'tracking_bootstrap_store_failed',
                'visitor_id' => $validated['visitorId'] ?? null,
                'session_id' => $validated['sessionId'] ?? null,
                'exception_message' => $exception->getMessage(),
            ]);

            report($exception);

            return response()->json([
                'message' => 'Unable to store tracking bootstrap.',
                'error_code' => 'tracking_bootstrap_store_failed',
                'error_id' => $incidentId,
            ], 500);
        }
    }
}
