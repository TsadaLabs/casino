<?php

namespace App\Http\Controllers\Api\Player;

use App\Http\Controllers\Controller;
use App\Services\PlayerAuthResponseService;
use App\Services\PlayerOAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PlayerOAuthController extends Controller
{
    public function redirect(string $provider, Request $request, PlayerOAuthService $oauth): RedirectResponse
    {
        $validated = $request->validate([
            'intent' => ['required', 'string', Rule::in(['login', 'register'])],
            'terms_accepted' => ['exclude_unless:intent,register', 'required', 'accepted'],
        ]);

        return redirect()->away($oauth->authorizationUrl(
            $provider,
            $request,
            $validated['intent'],
            (bool) ($validated['terms_accepted'] ?? false),
        ));
    }

    public function callback(string $provider, Request $request, PlayerOAuthService $oauth): RedirectResponse
    {
        try {
            $result = $oauth->handleCallback($provider, $request);
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            $message = (string) collect($errors)->flatten()->first();

            return redirect()->away($oauth->frontendCallbackUrl([
                'error' => 'oauth_failed',
                'provider' => $provider,
                'intent' => (string) $request->attributes->get('oauth_intent', 'login'),
                'message' => $message !== '' ? $message : 'OAuth sign in failed.',
            ]));
        }

        return redirect()->away($oauth->frontendCallbackUrl([
            'code' => $result['code'],
            'provider' => $provider,
            'intent' => $result['intent'],
        ]));
    }

    public function exchange(
        Request $request,
        PlayerOAuthService $oauth,
        PlayerAuthResponseService $authResponse,
    ): JsonResponse {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:255'],
            'device_name' => ['nullable', 'string', 'max:255'],
        ]);

        $user = $oauth->consumeExchangeCode($validated['code']);

        return response()->json([
            'data' => $authResponse->issueTokenPayload(
                $user,
                $request,
                $validated['device_name'] ?? 'player',
            ),
        ]);
    }
}
