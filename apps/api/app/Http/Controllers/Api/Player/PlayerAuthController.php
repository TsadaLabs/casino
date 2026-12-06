<?php

namespace App\Http\Controllers\Api\Player;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CountryResolutionService;
use App\Services\EmailOtpVerificationService;
use App\Services\PlayerAuthResponseService;
use App\Services\PlayerUsernameGenerator;
use App\Services\WalletProvisioningService;
use App\Settings\SecuritySettings;
use App\Support\Events\EventRecorder;
use App\Support\Events\EventType;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class PlayerAuthController extends Controller
{
    public function register(
        Request $request,
        CountryResolutionService $countryResolutionService,
        WalletProvisioningService $walletProvisioningService,
        EventRecorder $eventRecorder,
        EmailOtpVerificationService $emailOtpVerificationService,
        PlayerAuthResponseService $authResponse,
        PlayerUsernameGenerator $usernameGenerator,
    ): JsonResponse {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'device_name' => ['nullable', 'string', 'max:255'],
        ]);

        $countryId = $countryResolutionService->resolveCountryId($request);

        $user = User::query()->create([
            'email' => $validated['email'],
            'username' => $usernameGenerator->generate(),
            'password' => $validated['password'],
            'role' => 'player',
            'country_id' => $countryId,
        ]);

        $walletProvisioningService->provisionForUser($user);

        $requiresEmailVerification = (bool) app(SecuritySettings::class)->require_player_email_verification;

        if ($requiresEmailVerification) {
            $otpMeta = $emailOtpVerificationService->start($user, EmailOtpVerificationService::SCOPE_PLAYER_REGISTRATION);

            $eventRecorder->record(EventType::AUTH_PLAYER_REGISTERED, [
                'user_id' => $user->id,
                'source' => 'player_auth_controller',
                'event_details' => [
                    'email' => $user->email,
                    'device_name' => $validated['device_name'] ?? 'player',
                    'requires_email_verification' => true,
                ],
            ]);

            $eventRecorder->record(EventType::OTP_PLAYER_REQUESTED, [
                'user_id' => $user->id,
                'source' => 'player_auth_controller',
                'event_details' => [
                    'email' => $user->email,
                    'otp_expires_in_seconds' => $otpMeta['otp_expires_in_seconds'],
                    'resend_available_in_seconds' => $otpMeta['resend_available_in_seconds'],
                ],
            ]);

            return response()->json([
                'message' => 'Verification code has been sent to your email address.',
                'data' => [
                    'requires_email_verification' => true,
                    'otp_expires_in_seconds' => $otpMeta['otp_expires_in_seconds'],
                    'resend_available_in_seconds' => $otpMeta['resend_available_in_seconds'],
                ],
            ], 201);
        }

        $eventRecorder->record(EventType::AUTH_PLAYER_REGISTERED, [
            'user_id' => $user->id,
            'source' => 'player_auth_controller',
            'event_details' => [
                'email' => $user->email,
                'device_name' => $validated['device_name'] ?? 'player',
                'requires_email_verification' => false,
            ],
        ]);

        return response()->json([
            'data' => $authResponse->issueTokenPayload($user, $request, $validated['device_name'] ?? 'player'),
        ], 201);
    }

    public function login(
        Request $request,
        EventRecorder $eventRecorder,
        EmailOtpVerificationService $emailOtpVerificationService,
        PlayerAuthResponseService $authResponse,
    ): JsonResponse {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:255'],
        ]);

        $user = User::query()
            ->where('email', $validated['email'])
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            $eventRecorder->record(EventType::AUTH_PLAYER_LOGIN, [
                'user_id' => null,
                'error_code' => 'invalid_credentials',
                'source' => 'player_auth_controller',
                'event_details' => [
                    'email' => $validated['email'],
                    'status' => 'failed',
                ],
            ]);

            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        $requiresEmailVerification = (bool) app(SecuritySettings::class)->require_player_email_verification;

        if ($requiresEmailVerification && ! $user->hasVerifiedEmail()) {
            $otpResult = $emailOtpVerificationService->resend($user, EmailOtpVerificationService::SCOPE_PLAYER_REGISTRATION);
            $resendAvailableInSeconds = (int) data_get(
                $otpResult,
                'meta.resend_available_in_seconds',
                data_get($otpResult, 'resend_available_in_seconds', config('auth.player_registration_otp_resend_cooldown_seconds', 60)),
            );
            $otpExpiresInSeconds = (int) data_get($otpResult, 'otp_expires_in_seconds', config('auth.player_registration_otp_ttl_minutes', 10) * 60);

            $eventRecorder->record(EventType::AUTH_PLAYER_LOGIN, [
                'user_id' => $user->id,
                'error_code' => 'email_verification_required',
                'source' => 'player_auth_controller',
                'event_details' => [
                    'email' => $user->email,
                    'status' => 'failed',
                    'requires_email_verification' => true,
                ],
            ]);

            if (($otpResult['ok'] ?? false) === true) {
                $eventRecorder->record(EventType::OTP_PLAYER_RESEND_REQUESTED, [
                    'user_id' => $user->id,
                    'source' => 'player_auth_controller',
                    'event_details' => [
                        'email' => $user->email,
                        'reason' => 'login_email_verification_required',
                    ],
                ]);
            }

            return response()->json([
                'message' => 'Email verification is required.',
                'error_code' => 'EMAIL_VERIFICATION_REQUIRED',
                'errors' => [
                    'email' => ['Please verify your email before signing in.'],
                ],
                'data' => [
                    'requires_email_verification' => true,
                    'otp_expires_in_seconds' => $otpExpiresInSeconds,
                    'resend_available_in_seconds' => $resendAvailableInSeconds,
                ],
            ], 403);
        }

        $eventRecorder->record(EventType::AUTH_PLAYER_LOGIN, [
            'user_id' => $user->id,
            'source' => 'player_auth_controller',
            'event_details' => [
                'email' => $user->email,
                'device_name' => $validated['device_name'] ?? 'player',
                'status' => 'success',
            ],
        ]);

        return response()->json([
            'data' => $authResponse->issueTokenPayload($user, $request, $validated['device_name'] ?? 'player'),
        ]);
    }

    public function me(Request $request, PlayerAuthResponseService $authResponse): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'data' => [
                'user' => $authResponse->userPayload($user),
            ],
        ]);
    }

    public function requestPasswordReset(Request $request, EmailOtpVerificationService $emailOtpVerificationService): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $email = mb_strtolower(trim($validated['email']));

        $user = User::query()
            ->where('email', $email)
            ->where('role', 'player')
            ->first();

        if (! $user) {
            return response()->json([
                'message' => 'If this email exists, a password reset code will be sent shortly.',
            ]);
        }

        $result = $emailOtpVerificationService->resend($user, EmailOtpVerificationService::SCOPE_PLAYER_PASSWORD_RESET);

        if (! ($result['ok'] ?? false)) {
            return $this->otpErrorResponse($result);
        }

        return response()->json([
            'message' => 'Password reset code has been sent.',
            'data' => [
                'resend_available_in_seconds' => $result['resend_available_in_seconds'],
                'otp_expires_in_seconds' => $result['otp_expires_in_seconds'],
            ],
        ]);
    }

    public function resetPassword(Request $request, EmailOtpVerificationService $emailOtpVerificationService): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'code' => ['required', 'string', 'size:6'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::min(8)],
        ]);

        $email = mb_strtolower(trim($validated['email']));

        $user = User::query()
            ->where('email', $email)
            ->where('role', 'player')
            ->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => ['The selected email is invalid.'],
            ]);
        }

        $result = $emailOtpVerificationService->verify(
            $user,
            EmailOtpVerificationService::SCOPE_PLAYER_PASSWORD_RESET,
            $validated['code'],
        );

        if (! ($result['ok'] ?? false)) {
            return $this->otpErrorResponse($result);
        }

        $user->forceFill([
            'password' => $validated['password'],
            'remember_token' => Str::random(60),
        ])->save();

        $user->tokens()->delete();

        event(new PasswordReset($user));

        return response()->json([
            'message' => 'Your password has been updated.',
        ]);
    }

    public function requestEmailVerificationOtp(
        Request $request,
        EventRecorder $eventRecorder,
        EmailOtpVerificationService $emailOtpVerificationService,
    ): JsonResponse {
        $user = $request->user();

        if (! is_string($user->email) || $user->email === '') {
            throw ValidationException::withMessages([
                'email' => ['Add an email address before requesting email verification.'],
            ]);
        }

        if ($user->hasVerifiedEmail()) {
            return $this->otpErrorResponse([
                'message' => 'Email is already verified.',
                'error_code' => 'OTP_ALREADY_VERIFIED',
                'status' => 409,
                'field' => 'email',
            ]);
        }

        $result = $emailOtpVerificationService->resend($user, EmailOtpVerificationService::SCOPE_PLAYER_REGISTRATION);

        if (! ($result['ok'] ?? false)) {
            return $this->otpErrorResponse($result);
        }

        $eventRecorder->record(EventType::OTP_PLAYER_RESEND_REQUESTED, [
            'user_id' => $user->id,
            'source' => 'player_auth_controller',
            'event_details' => [
                'email' => $user->email,
                'reason' => 'account_email_verification_requested',
            ],
        ]);

        return response()->json([
            'message' => 'Verification code has been sent.',
            'data' => [
                'resend_available_in_seconds' => $result['resend_available_in_seconds'],
                'otp_expires_in_seconds' => $result['otp_expires_in_seconds'],
            ],
        ]);
    }

    public function verifyAuthenticatedEmailOtp(
        Request $request,
        EventRecorder $eventRecorder,
        EmailOtpVerificationService $emailOtpVerificationService,
        PlayerAuthResponseService $authResponse,
    ): JsonResponse {
        $validated = $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        $user = $request->user();

        if (! is_string($user->email) || $user->email === '') {
            throw ValidationException::withMessages([
                'email' => ['Add an email address before verifying it.'],
            ]);
        }

        $result = $emailOtpVerificationService->verify(
            $user,
            EmailOtpVerificationService::SCOPE_PLAYER_REGISTRATION,
            $validated['code'],
        );

        if (! ($result['ok'] ?? false)) {
            return $this->otpErrorResponse($result);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        $eventRecorder->record(EventType::OTP_PLAYER_VERIFIED, [
            'user_id' => $user->id,
            'source' => 'player_auth_controller',
            'event_details' => [
                'email' => $user->email,
                'reason' => 'account_email_verification_completed',
            ],
        ]);

        return response()->json([
            'data' => [
                'user' => $authResponse->userPayload($user->fresh()),
            ],
        ]);
    }

    public function verifyEmailOtp(
        Request $request,
        EventRecorder $eventRecorder,
        EmailOtpVerificationService $emailOtpVerificationService,
        PlayerAuthResponseService $authResponse,
    ): JsonResponse {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'code' => ['required', 'string', 'size:6'],
            'device_name' => ['nullable', 'string', 'max:255'],
        ]);

        $email = mb_strtolower(trim($validated['email']));

        $user = User::query()
            ->where('email', $email)
            ->where('role', 'player')
            ->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => ['The selected email is invalid.'],
            ]);
        }

        $result = $emailOtpVerificationService->verify(
            $user,
            EmailOtpVerificationService::SCOPE_PLAYER_REGISTRATION,
            $validated['code'],
        );

        if (! ($result['ok'] ?? false)) {
            return $this->otpErrorResponse($result);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        $eventRecorder->record(EventType::OTP_PLAYER_VERIFIED, [
            'user_id' => $user->id,
            'source' => 'player_auth_controller',
            'event_details' => [
                'email' => $user->email,
            ],
        ]);

        return response()->json([
            'data' => $authResponse->issueTokenPayload($user, $request, $validated['device_name'] ?? 'player'),
        ]);
    }

    public function resendEmailOtp(
        Request $request,
        EventRecorder $eventRecorder,
        EmailOtpVerificationService $emailOtpVerificationService,
    ): JsonResponse {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $email = mb_strtolower(trim($validated['email']));

        $user = User::query()
            ->where('email', $email)
            ->where('role', 'player')
            ->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => ['The selected email is invalid.'],
            ]);
        }

        $result = $emailOtpVerificationService->resend($user, EmailOtpVerificationService::SCOPE_PLAYER_REGISTRATION);

        if (! ($result['ok'] ?? false)) {
            return $this->otpErrorResponse($result);
        }

        $eventRecorder->record(EventType::OTP_PLAYER_RESEND_REQUESTED, [
            'user_id' => $user->id,
            'source' => 'player_auth_controller',
            'event_details' => [
                'email' => $user->email,
            ],
        ]);

        return response()->json([
            'message' => 'Verification code has been sent.',
            'data' => [
                'resend_available_in_seconds' => $result['resend_available_in_seconds'],
                'otp_expires_in_seconds' => $result['otp_expires_in_seconds'],
            ],
        ]);
    }

    /**
     * @param  array{message?:string,error_code?:string,status?:int,field?:string,meta?:array<string,mixed>}  $result
     */
    private function otpErrorResponse(array $result): JsonResponse
    {
        $message = (string) ($result['message'] ?? 'Verification code is invalid.');
        $field = (string) ($result['field'] ?? 'code');

        $payload = [
            'message' => $message,
            'error_code' => (string) ($result['error_code'] ?? 'OTP_INVALID'),
            'errors' => [
                $field => [$message],
            ],
        ];

        if (isset($result['meta']) && is_array($result['meta'])) {
            $payload['meta'] = $result['meta'];
        }

        return response()->json($payload, (int) ($result['status'] ?? 422));
    }
}
