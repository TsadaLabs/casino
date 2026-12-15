<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\AdminRegistrationOtpNotification;
use App\Services\EmailProviderService;
use App\Support\Events\EventRecorder;
use App\Support\Events\EventType;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Throwable;

class AdminAuthController extends Controller
{
    private const OTP_CACHE_KEY_PREFIX = 'admin_registration_otp:';

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasVerifiedEmail(), 403, 'Email verification is required.');

        return response()->json([
            'data' => ['user' => $user->only(['id', 'email', 'role'])],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:255'],
        ]);

        $user = User::query()
            ->where('email', $validated['email'])
            ->where('role', 'admin')
            ->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if (!$user->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Email verification is required.',
                'errors' => [
                    'email' => ['Please verify your email before signing in.'],
                ],
            ], 403);
        }

        $token = $user->createToken($validated['device_name'] ?? 'admin')->plainTextToken;

        return response()->json([
            'data' => [
                'token' => $token,
                'user' => [
                    'id' => $user->id,
                    'email' => $user->email,
                    'role' => $user->role,
                ],
            ],
        ]);
    }

    public function register(Request $request): JsonResponse
    {
        if (!$this->isDemoModeEnabled()) {
            abort(404);
        }

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'device_name' => ['nullable', 'string', 'max:255'],
        ]);

        $user = User::query()->create([
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => 'admin',
            'email_verified_at' => null,
        ]);

        $otpCode = $this->generateOtpCode();

        $this->storeOtpPayload($user->email, [
            'user_id' => $user->id,
            'code_hash' => Hash::make($otpCode),
            'attempts' => 0,
            'resend_count' => 0,
            'window_started_at' => now()->timestamp,
            'last_sent_at' => now()->timestamp,
            'expires_at' => now()->addMinutes($this->otpTtlMinutes())->timestamp,
        ]);

        $this->sendOtpNotification($user, $otpCode);

        app(EventRecorder::class)->record(EventType::OTP_ADMIN_REQUESTED, [
            'user_id' => $user->id,
            'source' => 'admin_auth_controller',
            'event_details' => [
                'email' => $user->email,
                'otp_expires_in_seconds' => $this->otpTtlMinutes() * 60,
                'resend_available_in_seconds' => $this->otpResendCooldownSeconds(),
            ],
        ]);

        return response()->json([
            'message' => 'Verification code has been sent to your email address.',
            'data' => [
                'requires_otp_verification' => true,
                'otp_expires_in_seconds' => $this->otpTtlMinutes() * 60,
                'resend_available_in_seconds' => $this->otpResendCooldownSeconds(),
            ],
        ], 201);
    }

    public function verifyOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'code' => ['required', 'string', 'size:6'],
            'device_name' => ['nullable', 'string', 'max:255'],
        ]);

        $email = mb_strtolower(trim($validated['email']));

        $user = User::query()
            ->where('email', $email)
            ->where('role', 'admin')
            ->first();

        if (!$user) {
            throw ValidationException::withMessages([
                'email' => ['The selected email is invalid.'],
            ]);
        }

        $payload = $this->getOtpPayload($email);

        if (!$payload) {
            return $this->otpErrorResponse('Verification code is invalid or expired.', 'OTP_INVALID_OR_EXPIRED');
        }

        if (($payload['expires_at'] ?? 0) < now()->timestamp) {
            Cache::forget($this->otpCacheKey($email));

            return $this->otpErrorResponse('Verification code is invalid or expired.', 'OTP_INVALID_OR_EXPIRED');
        }

        $attempts = (int) ($payload['attempts'] ?? 0);

        if ($attempts >= $this->otpMaxAttempts()) {
            Cache::forget($this->otpCacheKey($email));

            return $this->otpErrorResponse('Too many invalid attempts. Request a new code.', 'OTP_TOO_MANY_ATTEMPTS', 429);
        }

        if (!Hash::check($validated['code'], (string) ($payload['code_hash'] ?? ''))) {
            $payload['attempts'] = $attempts + 1;
            $this->storeOtpPayload($email, $payload);

            return $this->otpErrorResponse('Verification code is incorrect.', 'OTP_INVALID');
        }

        Cache::forget($this->otpCacheKey($email));

        if (!$user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        $token = $user->createToken($validated['device_name'] ?? 'admin-web')->plainTextToken;

        app(EventRecorder::class)->record(EventType::OTP_ADMIN_VERIFIED, [
            'user_id' => $user->id,
            'source' => 'admin_auth_controller',
            'event_details' => [
                'email' => $user->email,
            ],
        ]);

        return response()->json([
            'data' => [
                'token' => $token,
                'user' => [
                    'id' => $user->id,
                    'email' => $user->email,
                    'role' => $user->role,
                ],
            ],
        ]);
    }

    public function resendOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $email = mb_strtolower(trim($validated['email']));

        $user = User::query()
            ->where('email', $email)
            ->where('role', 'admin')
            ->first();

        if (!$user) {
            throw ValidationException::withMessages([
                'email' => ['The selected email is invalid.'],
            ]);
        }

        if ($user->hasVerifiedEmail()) {
            return $this->otpErrorResponse('Email is already verified.', 'OTP_ALREADY_VERIFIED', 409, 'email');
        }

        $payload = $this->getOtpPayload($email);

        if (!$payload) {
            return $this->otpErrorResponse('Verification session is missing or expired. Please register again.', 'OTP_SESSION_EXPIRED', 422, 'email');
        }

        $now = CarbonImmutable::now();
        $windowStartedAt = CarbonImmutable::createFromTimestamp((int) ($payload['window_started_at'] ?? $now->timestamp));

        $elapsed = $now->timestamp - (int) ($payload['last_sent_at'] ?? 0);

        if ($elapsed >= 0 && $elapsed < $this->otpResendCooldownSeconds()) {
            return response()->json([
                'message' => 'You can request a new code a bit later.',
                'error_code' => 'OTP_COOLDOWN',
                'errors' => [
                    'email' => ['You can request a new code a bit later.'],
                ],
                'meta' => [
                    'resend_available_in_seconds' => $this->otpResendCooldownSeconds() - $elapsed,
                ],
            ], 429);
        }

        if ($windowStartedAt->diffInHours($now) >= 24) {
            $payload['window_started_at'] = $now->timestamp;
            $payload['resend_count'] = 0;
        }

        $resendCount = (int) ($payload['resend_count'] ?? 0);

        if ($resendCount >= $this->otpResendLimitPerDay()) {
            return $this->otpErrorResponse('Resend limit reached. Please try again later.', 'OTP_RESEND_LIMIT', 429, 'email');
        }

        $otpCode = $this->generateOtpCode();

        $payload['code_hash'] = Hash::make($otpCode);
        $payload['attempts'] = 0;
        $payload['last_sent_at'] = $now->timestamp;
        $payload['resend_count'] = $resendCount + 1;
        $payload['expires_at'] = $now->addMinutes($this->otpTtlMinutes())->timestamp;

        $this->storeOtpPayload($email, $payload);
        $this->sendOtpNotification($user, $otpCode);

        app(EventRecorder::class)->record(EventType::OTP_ADMIN_RESEND_REQUESTED, [
            'user_id' => $user->id,
            'source' => 'admin_auth_controller',
            'event_details' => [
                'email' => $user->email,
                'resend_count' => $payload['resend_count'],
            ],
        ]);

        return response()->json([
            'message' => 'Verification code has been sent.',
            'data' => [
                'resend_available_in_seconds' => $this->otpResendCooldownSeconds(),
                'otp_expires_in_seconds' => $this->otpTtlMinutes() * 60,
            ],
        ]);
    }

    private function isDemoModeEnabled(): bool
    {
        return filter_var(config('app.demo_mode_enabled', false), FILTER_VALIDATE_BOOL);
    }

    private function otpCacheKey(string $email): string
    {
        return self::OTP_CACHE_KEY_PREFIX . sha1(mb_strtolower(trim($email)));
    }

    /**
     * @return array{user_id:int,code_hash:string,attempts:int,resend_count:int,window_started_at:int,last_sent_at:int,expires_at:int}|null
     */
    private function getOtpPayload(string $email): ?array
    {
        $payload = Cache::get($this->otpCacheKey($email));

        if (!is_array($payload) || !isset($payload['code_hash'], $payload['expires_at'], $payload['user_id'])) {
            return null;
        }

        return $payload;
    }

    private function storeOtpPayload(string $email, array $payload): void
    {
        $expiresAt = CarbonImmutable::createFromTimestamp((int) $payload['expires_at']);
        $ttlSeconds = max(1, now()->diffInSeconds($expiresAt, false));

        Cache::put($this->otpCacheKey($email), $payload, now()->addSeconds($ttlSeconds));
    }

    private function sendOtpNotification(User $user, string $otpCode): void
    {
        $emailProviderService = app(EmailProviderService::class);
        $delivery = $emailProviderService->resolveVerificationMailer();
        $mailer = $delivery['mailer'];
        $resendApiKey = $delivery['resend_api_key'];

        if ($mailer === 'resend' && is_string($resendApiKey) && $resendApiKey !== '') {
            config(['services.resend.key' => $resendApiKey]);
        }

        try {
            $user->notify(new AdminRegistrationOtpNotification($otpCode, $mailer));
            $emailProviderService->logResendEvent('admin_registration_otp_sent', [
                'incident_id' => $delivery['incident_id'],
                'delivery_mailer' => $mailer,
                'reason' => $delivery['reason'],
                'user_id' => $user->id,
            ]);
        } catch (Throwable $exception) {
            $emailProviderService->logResendError('admin_registration_otp_send_failed', 'Failed to send admin registration OTP.', [
                'incident_id' => $delivery['incident_id'],
                'delivery_mailer' => $mailer,
                'reason' => $delivery['reason'],
                'user_id' => $user->id,
            ]);

            throw $exception;
        }
    }

    private function generateOtpCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private function otpTtlMinutes(): int
    {
        return max(1, (int) config('auth.admin_registration_otp_ttl_minutes', 10));
    }

    private function otpResendCooldownSeconds(): int
    {
        return max(1, (int) config('auth.admin_registration_otp_resend_cooldown_seconds', 60));
    }

    private function otpResendLimitPerDay(): int
    {
        return max(1, (int) config('auth.admin_registration_otp_resend_limit_per_day', 5));
    }

    private function otpMaxAttempts(): int
    {
        return max(1, (int) config('auth.admin_registration_otp_max_attempts', 5));
    }

    private function otpErrorResponse(
        string $message,
        string $errorCode,
        int $status = 422,
        string $field = 'code',
        array $meta = [],
    ): JsonResponse {
        return response()->json([
            'message' => $message,
            'error_code' => $errorCode,
            'errors' => [
                $field => [$message],
            ],
            'meta' => $meta,
        ], $status);
    }
}
