<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Services\CountryResolutionService;
use App\Settings\GeneralSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PublicCountryAccessController extends Controller
{
    public function check(
        Request $request,
        CountryResolutionService $countryResolutionService,
        GeneralSettings $generalSettings,
    ): JsonResponse
    {
        $countryCode = $countryResolutionService->resolveCountryCode($request);

        if ($countryCode === null) {
            return response()->json([
                'data' => [
                    'is_allowed' => true,
                    'country_code' => null,
                    'error_code' => null,
                    'error_description' => null,
                    'incident_id' => null,
                ],
            ]);
        }

        $countryId = $countryResolutionService->resolveCountryIdByCode($countryCode);

        if ($countryId === null) {
            return response()->json([
                'data' => [
                    'is_allowed' => true,
                    'country_code' => $countryCode,
                    'error_code' => null,
                    'error_description' => null,
                    'incident_id' => null,
                ],
            ]);
        }

        $isRestricted = (bool) Country::query()
            ->whereKey($countryId)
            ->value('is_restricted');

        if (! $isRestricted) {
            return response()->json([
                'data' => [
                    'is_allowed' => true,
                    'country_code' => $countryCode,
                    'error_code' => null,
                    'error_description' => null,
                    'incident_id' => null,
                ],
            ]);
        }

        $incidentId = uniqid('country_access_blocked_', true);

        Log::warning('public.country_access.blocked_country', [
            'incident_id' => $incidentId,
            'provider_name' => 'cloudflare',
            'error_code' => 'country_blocked',
            'country_code' => $countryCode,
            'country_id' => $countryId,
            'request_path' => $request->path(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'data' => [
                'is_allowed' => false,
                'country_code' => $countryCode,
                'error_code' => 'country_blocked',
                'error_description' => 'Service is unavailable in your country.',
                'incident_id' => $incidentId,
                'branding' => [
                    'name' => $generalSettings->name,
                    'square_logo_url' => $generalSettings->square_logo_url,
                ],
            ],
        ]);
    }
}
