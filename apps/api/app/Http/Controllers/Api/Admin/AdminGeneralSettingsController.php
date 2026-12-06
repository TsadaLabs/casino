<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Settings\GeneralSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminGeneralSettingsController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json([
            'data' => $this->settingsData(app(GeneralSettings::class)),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'horizontal_logo_url' => ['nullable', 'string', 'max:2048'],
            'square_logo_url' => ['nullable', 'string', 'max:2048'],
        ]);

        $settings = app(GeneralSettings::class);
        $settings->horizontal_logo_url = $this->nullableUrl($validated['horizontal_logo_url'] ?? null);
        $settings->square_logo_url = $this->nullableUrl($validated['square_logo_url'] ?? null);
        $settings->save();

        return response()->json([
            'data' => $this->settingsData($settings),
        ]);
    }

    /**
     * @return array{name: string, horizontal_logo_url: ?string, square_logo_url: ?string}
     */
    private function settingsData(GeneralSettings $settings): array
    {
        return [
            'name' => $settings->name,
            'horizontal_logo_url' => $settings->horizontal_logo_url,
            'square_logo_url' => $settings->square_logo_url,
        ];
    }

    private function nullableUrl(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
