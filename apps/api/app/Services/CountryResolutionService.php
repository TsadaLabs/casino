<?php

namespace App\Services;

use App\Models\Country;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class CountryResolutionService
{
    /**
     * @var array<string, int>
     */
    private array $countryIdsByCode = [];

    public function resolveCountryCode(Request $request): ?string
    {
        $rawHeader = $request->header('CF-IPCountry');
        $incidentId = uniqid('country_resolve_', true);

        if (!is_string($rawHeader) || trim($rawHeader) === '') {
            Log::warning('player.country_resolution.missing_header', [
                'incident_id' => $incidentId,
                'provider_name' => 'cloudflare',
                'error_code' => 'missing_country_header',
                'header_name' => 'CF-IPCountry',
            ]);

            return null;
        }

        $countryCode = strtoupper(trim($rawHeader));

        if (!preg_match('/^[A-Z]{2}$/', $countryCode)) {
            Log::warning('player.country_resolution.invalid_header_format', [
                'incident_id' => $incidentId,
                'provider_name' => 'cloudflare',
                'error_code' => 'invalid_country_header_format',
                'header_name' => 'CF-IPCountry',
                'header_value' => $rawHeader,
            ]);

            return null;
        }

        return $countryCode;
    }

    public function resolveCountryId(Request $request): ?int
    {
        $countryCode = $this->resolveCountryCode($request);

        if ($countryCode === null) {
            return null;
        }

        return $this->resolveCountryIdByCode($countryCode);
    }

    public function resolveCountryIdByCode(string $countryCode): ?int
    {
        $countryCode = strtoupper(trim($countryCode));
        $incidentId = uniqid('country_resolve_', true);

        if (array_key_exists($countryCode, $this->countryIdsByCode)) {
            return $this->countryIdsByCode[$countryCode];
        }

        $country = Country::query()
            ->select(['id'])
            ->where('code', $countryCode)
            ->first();

        if (!$country) {
            Log::warning('player.country_resolution.country_not_found', [
                'incident_id' => $incidentId,
                'provider_name' => 'cloudflare',
                'error_code' => 'country_not_found',
                'header_name' => 'CF-IPCountry',
                'country_code' => $countryCode,
            ]);

            return null;
        }

        $this->countryIdsByCode[$countryCode] = (int) $country->id;

        return $this->countryIdsByCode[$countryCode];
    }
}
