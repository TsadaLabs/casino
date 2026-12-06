<?php

namespace App\Http\Controllers\Api\Player;

use App\Http\Controllers\Controller;
use App\Services\PlayerPasswordlessAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlayerPasswordlessAuthController extends Controller
{
    public function start(Request $request, PlayerPasswordlessAuthService $service): JsonResponse
    {
        $validated = $request->validate([
            'intent' => ['required', 'string', Rule::in(['login', 'register'])],
            'identifier' => ['required', 'string', 'max:255'],
            'terms_accepted' => ['exclude_unless:intent,register', 'required', 'accepted'],
            'device_name' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json([
            'message' => 'Verification code sent.',
            'data' => $service->start(
                $request,
                $validated['intent'],
                $validated['identifier'],
                (bool) ($validated['terms_accepted'] ?? false),
                $validated['device_name'] ?? 'player',
            ),
        ]);
    }

    public function verify(Request $request, PlayerPasswordlessAuthService $service): JsonResponse
    {
        $validated = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'code' => ['required', 'digits:6'],
        ]);

        return response()->json([
            'data' => $service->verify($request, $validated['challenge_id'], $validated['code']),
        ]);
    }

    public function resend(Request $request, PlayerPasswordlessAuthService $service): JsonResponse
    {
        $validated = $request->validate([
            'challenge_id' => ['required', 'uuid'],
        ]);

        return response()->json([
            'message' => 'A new verification code was sent.',
            'data' => $service->resend($validated['challenge_id']),
        ]);
    }
}
