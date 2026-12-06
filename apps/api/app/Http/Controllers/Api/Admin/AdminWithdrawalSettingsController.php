<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Settings\WithdrawalSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AdminWithdrawalSettingsController extends Controller
{
    public function show(): JsonResponse
    {
        $settings = app(WithdrawalSettings::class);
        $defaultCurrency = $this->resolveDefaultCurrency();
        $precision = (int) ($defaultCurrency?->precision ?? 2);
        $thresholdMinor = max(0, (int) $settings->manual_approval_threshold_minor);

        return response()->json([
            'data' => [
                'manual_approval_enabled' => (bool) $settings->manual_approval_enabled,
                'manual_approval_threshold_major' => $this->minorToMajor($thresholdMinor, $precision),
                'manual_approval_threshold_minor' => $thresholdMinor,
                'default_currency' => $defaultCurrency ? [
                    'id' => $defaultCurrency->id,
                    'code' => $defaultCurrency->code,
                    'symbol' => $defaultCurrency->symbol,
                    'precision' => $precision,
                ] : null,
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'manual_approval_enabled' => ['required', 'boolean'],
            'manual_approval_threshold_major' => ['required', 'numeric', 'min:0'],
        ]);

        $defaultCurrency = $this->resolveDefaultCurrency();
        $precision = (int) ($defaultCurrency?->precision ?? 2);
        $thresholdMinor = $this->majorToMinor((string) $request->input('manual_approval_threshold_major'), $precision);

        $settings = app(WithdrawalSettings::class);
        $settings->manual_approval_enabled = (bool) $validated['manual_approval_enabled'];
        $settings->manual_approval_threshold_minor = $thresholdMinor;
        $settings->save();

        return response()->json([
            'data' => [
                'manual_approval_enabled' => (bool) $settings->manual_approval_enabled,
                'manual_approval_threshold_major' => $this->minorToMajor(max(0, (int) $settings->manual_approval_threshold_minor), $precision),
                'manual_approval_threshold_minor' => max(0, (int) $settings->manual_approval_threshold_minor),
                'default_currency' => $defaultCurrency ? [
                    'id' => $defaultCurrency->id,
                    'code' => $defaultCurrency->code,
                    'symbol' => $defaultCurrency->symbol,
                    'precision' => $precision,
                ] : null,
            ],
        ]);
    }

    private function resolveDefaultCurrency(): ?Currency
    {
        return Currency::query()
            ->orderByDesc('is_default')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();
    }

    private function minorToMajor(int $minor, int $precision): float
    {
        if ($precision <= 0) {
            return (float) $minor;
        }

        return round($minor / (10 ** $precision), $precision);
    }

    private function majorToMinor(string $majorRaw, int $precision): int
    {
        $major = trim($majorRaw);

        if ($major === '' || ! preg_match('/^\d+(?:\.\d+)?$/', $major)) {
            throw ValidationException::withMessages([
                'manual_approval_threshold_major' => ['The manual approval threshold must be a valid positive decimal number.'],
            ]);
        }

        [$whole, $fraction] = array_pad(explode('.', $major, 2), 2, '');

        if (strlen($fraction) > $precision) {
            throw ValidationException::withMessages([
                'manual_approval_threshold_major' => [sprintf('The manual approval threshold must not have more than %d decimal places.', $precision)],
            ]);
        }

        $normalizedFraction = str_pad($fraction, $precision, '0');

        return ((int) $whole * (10 ** $precision)) + (int) $normalizedFraction;
    }
}
