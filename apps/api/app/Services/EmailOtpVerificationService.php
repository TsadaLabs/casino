<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\AdminRegistrationOtpNotification;
use App\Notifications\PlayerPasswordResetOtpNotification;
use App\Notifications\PlayerRegistrationOtpNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Throwable;

class EmailOtpVerificationService
{
    public const SCOPE_ADMIN_REGISTRATION = 'admin_registration';
    public const SCOPE_PLAYER_REGISTRATION = 'player_registration';
    public const SCOPE_PLAYER_PASSWORD_RESET = 'player_password_reset';

    public function __construct(
        private readonly EmailProviderService $emailProviderService,
    ) {
    }

    /**
     * @return array{otp_expires_in_seconds:int,resend_available_in_seconds:int}
     */
    public function start(User $user, string $scope): array
    {
        $otpCode = $this->generateOtpCode();

        $this->storePayload($scope, $user->email, [
            'user_id' => $user->id,
            'code_hash' => Hash::make($otpCode),
            'attempts' => 0,
            'resend_count' => 0,
            'window_started_at' => now()->timestamp,
            'last_sent_at' => now()->timestamp,
            'expires_at' => now()->addMinutes($this->ttlMinutes($scope))->timestamp,
        ]);

        $this->sendNotification($scope, $user, $otpCode);

        return [
            'otp_expires_in_seconds' => $this->ttlMinutes($scope) * 60,
            'resend_available_in_seconds' => $this->resendCooldownSeconds($scope),
        ];
    }

    /**
     * @return array{ok:bool,error_code?:string,message?:string,status?:int,field?:string}
     */
    public function verify(User $user, string $scope, string $code): array
    {
        $email = $this->normalizeEmail($user->email);
        $payload = $this->getPayload($scope, $email);

        if (! $payload) {
            return $this->failure('Verification code is invalid or expired.', 'OTP_INVALID_OR_EXPIRED');
        }

        if (($payload['expires_at'] ?? 0) < now()->timestamp) {
            Cache::forget($this->cacheKey($scope, $email));

            return $this->failure('Verification code is invalid or expired.', 'OTP_INVALID_OR_EXPIRED');
        }

        if ((int) ($payload['user_id'] ?? 0) !== (int) $user->id) {
            return $this->failure('Verification code is invalid or expired.', 'OTP_INVALID_OR_EXPIRED');
        }

        $attempts = (int) ($payload['attempts'] ?? 0);

        if ($attempts >= $this->maxAttempts($scope)) {
            Cache::forget($this->cacheKey($scope, $email));

            return $this->failure('Too many invalid attempts. Request a new code.', 'OTP_TOO_MANY_ATTEMPTS', 429);
        }

        if (! Hash::check($code, (string) ($payload['code_hash'] ?? ''))) {
            $payload['attempts'] = $attempts + 1;
            $this->storePayload($scope, $email, $payload);

            return $this->failure('Verification code is incorrect.', 'OTP_INVALID');
        }

        Cache::forget($this->cacheKey($scope, $email));

        return ['ok' => true];
    }

    /**
     * @return array{ok:bool,resend_available_in_seconds?:int,otp_expires_in_seconds?:int,error_code?:string,message?:string,status?:int,field?:string,meta?:array<string,mixed>}
     */
    public function resend(User $user, string $scope): array
    {
        if ($this->scopeRequiresUnverifiedEmail($scope) && $user->hasVerifiedEmail()) {
            return $this->failure('Email is already verified.', 'OTP_ALREADY_VERIFIED', 409, 'email');
        }

        $email = $this->normalizeEmail($user->email);
        $payload = $this->getPayload($scope, $email);

        if (! $payload) {
            $meta = $this->start($user, $scope);

            return [
                'ok' => true,
                'resend_available_in_seconds' => $meta['resend_available_in_seconds'],
                'otp_expires_in_seconds' => $meta['otp_expires_in_seconds'],
            ];
        }

        $now = CarbonImmutable::now();
        $elapsed = $now->timestamp - (int) ($payload['last_sent_at'] ?? 0);
        $cooldown = $this->resendCooldownSeconds($scope);

        if ($elapsed >= 0 && $elapsed < $cooldown) {
            return $this->failure('You can request a new code a bit later.', 'OTP_COOLDOWN', 429, 'email', [
                'resend_available_in_seconds' => $cooldown - $elapsed,
            ]);
        }

        $windowStartedAt = CarbonImmutable::createFromTimestamp((int) ($payload['window_started_at'] ?? $now->timestamp));

        if ($windowStartedAt->diffInHours($now) >= 24) {
            $payload['window_started_at'] = $now->timestamp;
            $payload['resend_count'] = 0;
        }

        $resendCount = (int) ($payload['resend_count'] ?? 0);

        if ($resendCount >= $this->resendLimitPerDay($scope)) {
            return $this->failure('Resend limit reached. Please try again later.', 'OTP_RESEND_LIMIT', 429, 'email');
        }

        $otpCode = $this->generateOtpCode();

        $payload['code_hash'] = Hash::make($otpCode);
        $payload['attempts'] = 0;
        $payload['last_sent_at'] = $now->timestamp;
        $payload['resend_count'] = $resendCount + 1;
        $payload['expires_at'] = $now->addMinutes($this->ttlMinutes($scope))->timestamp;

        $this->storePayload($scope, $email, $payload);
        $this->sendNotification($scope, $user, $otpCode);

        return [
            'ok' => true,
            'resend_available_in_seconds' => $cooldown,
            'otp_expires_in_seconds' => $this->ttlMinutes($scope) * 60,
        ];
    }

    public function cacheKey(string $scope, string $email): string
    {
        return $scope . '_otp:' . sha1($this->normalizeEmail($email));
    }

    private function getPayload(string $scope, string $email): ?array
    {
        $payload = Cache::get($this->cacheKey($scope, $email));

        if (! is_array($payload) || ! isset($payload['code_hash'], $payload['expires_at'], $payload['user_id'])) {
            return null;
        }

        return $payload;
    }

    private function storePayload(string $scope, string $email, array $payload): void
    {
        $expiresAt = CarbonImmutable::createFromTimestamp((int) $payload['expires_at']);
        $ttlSeconds = max(1, now()->diffInSeconds($expiresAt, false));

        Cache::put($this->cacheKey($scope, $email), $payload, now()->addSeconds($ttlSeconds));
    }

    private function sendNotification(string $scope, User $user, string $otpCode): void
    {
        $delivery = $this->emailProviderService->resolveVerificationMailer();
        $mailer = $delivery['mailer'];
        $resendApiKey = $delivery['resend_api_key'];

        if ($mailer === 'resend' && is_string($resendApiKey) && $resendApiKey !== '') {
            config(['services.resend.key' => $resendApiKey]);
        }

        try {
            $notification = match ($scope) {
                self::SCOPE_ADMIN_REGISTRATION => new AdminRegistrationOtpNotification($otpCode, $mailer),
                self::SCOPE_PLAYER_REGISTRATION => new PlayerRegistrationOtpNotification($otpCode, $mailer),
                self::SCOPE_PLAYER_PASSWORD_RESET => new PlayerPasswordResetOtpNotification($otpCode, $mailer),
                default => throw new \InvalidArgumentException("Unsupported OTP scope [{$scope}]."),
            };

            $user->notify($notification);
            $this->emailProviderService->logResendEvent($this->sentEmailEventName($scope), [
                'incident_id' => $delivery['incident_id'],
                'delivery_mailer' => $mailer,
                'reason' => $delivery['reason'],
                'user_id' => $user->id,
            ]);
        } catch (Throwable $exception) {
            $this->emailProviderService->logResendError($this->sendFailedErrorCode($scope), 'Failed to send OTP.', [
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

    private function ttlMinutes(string $scope): int
    {
        return max(1, (int) match ($scope) {
            self::SCOPE_PLAYER_REGISTRATION => config('auth.player_registration_otp_ttl_minutes', 10),
            self::SCOPE_PLAYER_PASSWORD_RESET => config('auth.player_password_reset_otp_ttl_minutes', config('auth.player_registration_otp_ttl_minutes', 10)),
            default => config('auth.admin_registration_otp_ttl_minutes', 10),
        });
    }

    private function resendCooldownSeconds(string $scope): int
    {
        return max(1, (int) match ($scope) {
            self::SCOPE_PLAYER_REGISTRATION => config('auth.player_registration_otp_resend_cooldown_seconds', 60),
            self::SCOPE_PLAYER_PASSWORD_RESET => config('auth.player_password_reset_otp_resend_cooldown_seconds', config('auth.player_registration_otp_resend_cooldown_seconds', 60)),
            default => config('auth.admin_registration_otp_resend_cooldown_seconds', 60),
        });
    }

    private function resendLimitPerDay(string $scope): int
    {
        return max(1, (int) match ($scope) {
            self::SCOPE_PLAYER_REGISTRATION => config('auth.player_registration_otp_resend_limit_per_day', 5),
            self::SCOPE_PLAYER_PASSWORD_RESET => config('auth.player_password_reset_otp_resend_limit_per_day', config('auth.player_registration_otp_resend_limit_per_day', 5)),
            default => config('auth.admin_registration_otp_resend_limit_per_day', 5),
        });
    }

    private function maxAttempts(string $scope): int
    {
        return max(1, (int) match ($scope) {
            self::SCOPE_PLAYER_REGISTRATION => config('auth.player_registration_otp_max_attempts', 5),
            self::SCOPE_PLAYER_PASSWORD_RESET => config('auth.player_password_reset_otp_max_attempts', config('auth.player_registration_otp_max_attempts', 5)),
            default => config('auth.admin_registration_otp_max_attempts', 5),
        });
    }

    private function sentEmailEventName(string $scope): string
    {
        return match ($scope) {
            self::SCOPE_PLAYER_REGISTRATION => 'player_registration_otp_sent',
            self::SCOPE_PLAYER_PASSWORD_RESET => 'player_password_reset_otp_sent',
            default => 'admin_registration_otp_sent',
        };
    }

    private function sendFailedErrorCode(string $scope): string
    {
        return match ($scope) {
            self::SCOPE_PLAYER_REGISTRATION => 'player_registration_otp_send_failed',
            self::SCOPE_PLAYER_PASSWORD_RESET => 'player_password_reset_otp_send_failed',
            default => 'admin_registration_otp_send_failed',
        };
    }

    private function scopeRequiresUnverifiedEmail(string $scope): bool
    {
        return in_array($scope, [
            self::SCOPE_ADMIN_REGISTRATION,
            self::SCOPE_PLAYER_REGISTRATION,
        ], true);
    }

    private function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * @return array{ok:false,error_code:string,message:string,status:int,field:string,meta?:array<string,mixed>}
     */
    private function failure(string $message, string $errorCode, int $status = 422, string $field = 'code', array $meta = []): array
    {
        $payload = [
            'ok' => false,
            'message' => $message,
            'error_code' => $errorCode,
            'status' => $status,
            'field' => $field,
        ];

        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return $payload;
    }
}
