<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Settings\SecuritySettings;
use App\Support\Events\EventRecorder;
use App\Support\Events\EventType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminSecuritySettingsController extends Controller
{
    public function show(): JsonResponse
    {
        $settings = app(SecuritySettings::class);

        return response()->json([
            'data' => [
                'registration_flow' => $settings->registration_flow,
                'require_player_email_verification' => (bool) $settings->require_player_email_verification,
            ],
        ]);
    }

    public function update(Request $request, EventRecorder $eventRecorder): JsonResponse
    {
        $validated = $request->validate([
            'registration_flow' => ['required', 'string', Rule::in([
                SecuritySettings::REGISTRATION_FLOW_EMAIL,
                SecuritySettings::REGISTRATION_FLOW_PHONE,
            ])],
            'require_player_email_verification' => ['sometimes', 'boolean'],
        ]);

        $settings = app(SecuritySettings::class);
        $previousRegistrationFlow = $settings->registration_flow;
        $previousValue = (bool) $settings->require_player_email_verification;
        $settings->registration_flow = $validated['registration_flow'];
        if (array_key_exists('require_player_email_verification', $validated)) {
            $settings->require_player_email_verification = (bool) $validated['require_player_email_verification'];
        }
        $settings->save();

        $eventRecorder->record(EventType::SECURITY_SETTINGS_UPDATED, [
            'user_id' => $request->user()?->id,
            'source' => 'admin_security_settings_controller',
            'event_details' => [
                'registration_flow' => $settings->registration_flow,
                'previous_registration_flow' => $previousRegistrationFlow,
                'require_player_email_verification' => (bool) $settings->require_player_email_verification,
                'previous_require_player_email_verification' => $previousValue,
            ],
        ]);

        return response()->json([
            'data' => [
                'registration_flow' => $settings->registration_flow,
                'require_player_email_verification' => (bool) $settings->require_player_email_verification,
            ],
        ]);
    }
}
