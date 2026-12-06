<?php

namespace App\Services;

use App\Contracts\SmsSender;
use App\Models\User;
use App\Notifications\PlayerPasswordlessOtpNotification;
use App\Settings\SecuritySettings;
use App\Support\Events\EventRecorder;
use App\Support\Events\EventType;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

class PlayerPasswordlessAuthService
{
    public function __construct(
        private readonly SmsSender $smsSender,
        private readonly RateLimiter $rateLimiter,
        private readonly NigerianPhoneNumberService $phoneNumberService,
        private readonly EmailProviderService $emailProviderService,
        private readonly CountryResolutionService $countryResolutionService,
        private readonly WalletProvisioningService $walletProvisioningService,
        private readonly PlayerUsernameGenerator $usernameGenerator,
        private readonly PlayerAuthResponseService $authResponse,
        private readonly EventRecorder $eventRecorder,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function start(
        Request $request,
        string $intent,
        string $rawIdentifier,
        bool $termsAccepted,
        string $deviceName,
    ): array {
        $type = app(SecuritySettings::class)->registration_flow;
        $identifier = $this->normalizeIdentifier($type, $rawIdentifier);
        $rateLimitKey = $this->startRateLimitKey($type, $identifier);

        if ($this->rateLimiter->tooManyAttempts($rateLimitKey, $this->startLimitPerHour())) {
            $retryAfter = $this->rateLimiter->availableIn($rateLimitKey);

            throw new TooManyRequestsHttpException(
                $retryAfter,
                'Too many verification codes requested. Please try again later.',
            );
        }

        $challengeId = (string) Str::uuid();
        $otpCode = $this->generateOtpCode();
        $now = now()->timestamp;

        $payload = [
            'type' => $type,
            'intent' => $intent,
            'identifier' => $identifier,
            'code_hash' => Hash::make($otpCode),
            'attempts' => 0,
            'resend_count' => 0,
            'last_sent_at' => $now,
            'expires_at' => now()->addMinutes($this->ttlMinutes())->timestamp,
            'device_name' => $deviceName,
            'country_id' => $this->countryResolutionService->resolveCountryId($request),
            'terms_accepted_at' => $intent === 'register' && $termsAccepted ? now()->toISOString() : null,
        ];

        $this->deliverSafely($type, $identifier, $otpCode);
        $this->rateLimiter->hit($rateLimitKey, 3600);
        $this->store($challengeId, $payload);

        $this->eventRecorder->record(EventType::OTP_PLAYER_REQUESTED, [
            'source' => 'player_passwordless_auth_service',
            'event_details' => [
                'identifier_type' => $type,
                'intent' => $intent,
                'challenge_id' => $challengeId,
            ],
        ]);

        return $this->challengeResponse($challengeId, $payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function resend(string $challengeId): array
    {
        $payload = $this->payload($challengeId);
        $now = CarbonImmutable::now();
        $elapsed = $now->timestamp - (int) $payload['last_sent_at'];

        if ($elapsed >= 0 && $elapsed < $this->resendCooldownSeconds()) {
            throw ValidationException::withMessages([
                'challenge_id' => ['You can request a new code in '.($this->resendCooldownSeconds() - $elapsed).' seconds.'],
            ]);
        }

        if ((int) $payload['resend_count'] >= $this->resendLimit()) {
            throw ValidationException::withMessages([
                'challenge_id' => ['Resend limit reached. Start again later.'],
            ]);
        }

        $otpCode = $this->generateOtpCode();
        $payload['code_hash'] = Hash::make($otpCode);
        $payload['attempts'] = 0;
        $payload['resend_count'] = (int) $payload['resend_count'] + 1;
        $payload['last_sent_at'] = $now->timestamp;
        $payload['expires_at'] = $now->addMinutes($this->ttlMinutes())->timestamp;

        $this->deliverSafely((string) $payload['type'], (string) $payload['identifier'], $otpCode);
        $this->store($challengeId, $payload);

        $this->eventRecorder->record(EventType::OTP_PLAYER_RESEND_REQUESTED, [
            'source' => 'player_passwordless_auth_service',
            'event_details' => [
                'identifier_type' => $payload['type'],
                'intent' => $payload['intent'],
                'challenge_id' => $challengeId,
            ],
        ]);

        return $this->challengeResponse($challengeId, $payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function verify(Request $request, string $challengeId, string $code): array
    {
        $payload = $this->payload($challengeId);
        $attempts = (int) $payload['attempts'];

        if ($attempts >= $this->maxAttempts()) {
            Cache::forget($this->cacheKey($challengeId));

            throw ValidationException::withMessages([
                'code' => ['Too many invalid attempts. Request a new code.'],
            ]);
        }

        if (! Hash::check($code, (string) $payload['code_hash'])) {
            $payload['attempts'] = $attempts + 1;
            $this->store($challengeId, $payload);

            throw ValidationException::withMessages([
                'code' => ['The verification code is incorrect.'],
            ]);
        }

        Cache::forget($this->cacheKey($challengeId));

        [$user, $created] = DB::transaction(function () use ($payload): array {
            $type = (string) $payload['type'];
            $intent = (string) $payload['intent'];
            $identifier = (string) $payload['identifier'];
            $user = User::query()->where($type, $identifier)->lockForUpdate()->first();

            if ($user && $user->role !== 'player') {
                throw ValidationException::withMessages([
                    'code' => ['Unable to continue with this identifier.'],
                ]);
            }

            $created = false;

            if (! $user) {
                if ($intent === 'login') {
                    throw ValidationException::withMessages([
                        'identifier' => ['No account was found. Register to create one.'],
                    ]);
                }

                $user = User::query()->create([
                    'email' => $type === SecuritySettings::REGISTRATION_FLOW_EMAIL ? $identifier : null,
                    'email_verified_at' => $type === SecuritySettings::REGISTRATION_FLOW_EMAIL ? now() : null,
                    'phone' => $type === SecuritySettings::REGISTRATION_FLOW_PHONE ? $identifier : null,
                    'phone_verified_at' => $type === SecuritySettings::REGISTRATION_FLOW_PHONE ? now() : null,
                    'username' => $this->usernameGenerator->generate(),
                    'password' => null,
                    'role' => 'player',
                    'country_id' => $payload['country_id'] ?? null,
                    'terms_accepted_at' => $payload['terms_accepted_at'] ?? null,
                ]);

                $this->walletProvisioningService->provisionForUser($user);
                $created = true;
            } else {
                if ($intent === 'register' && ! $user->terms_accepted_at && $payload['terms_accepted_at']) {
                    $user->forceFill(['terms_accepted_at' => $payload['terms_accepted_at']])->save();
                }

                if ($type === SecuritySettings::REGISTRATION_FLOW_EMAIL && ! $user->hasVerifiedEmail()) {
                    $user->markEmailAsVerified();
                } elseif ($type === SecuritySettings::REGISTRATION_FLOW_PHONE && ! $user->hasVerifiedPhone()) {
                    $user->markPhoneAsVerified();
                }
            }

            return [$user->fresh(), $created];
        });

        $eventType = $created ? EventType::AUTH_PLAYER_REGISTERED : EventType::AUTH_PLAYER_LOGIN;

        $this->eventRecorder->record($eventType, [
            'user_id' => $user->id,
            'source' => 'player_passwordless_auth_service',
            'event_details' => [
                'identifier_type' => $payload['type'],
                'intent' => $payload['intent'],
                'device_name' => $payload['device_name'],
                'status' => 'success',
                'terms_accepted_at' => $payload['terms_accepted_at'],
            ],
        ]);

        $this->eventRecorder->record(EventType::OTP_PLAYER_VERIFIED, [
            'user_id' => $user->id,
            'source' => 'player_passwordless_auth_service',
            'event_details' => [
                'identifier_type' => $payload['type'],
                'intent' => $payload['intent'],
                'challenge_id' => $challengeId,
            ],
        ]);

        return $this->authResponse->issueTokenPayload(
            $user,
            $request,
            (string) $payload['device_name'],
        );
    }

    private function normalizeIdentifier(string $type, string $identifier): string
    {
        if ($type === SecuritySettings::REGISTRATION_FLOW_PHONE) {
            return $this->phoneNumberService->normalize($identifier);
        }

        $email = mb_strtolower(trim($identifier));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255) {
            throw ValidationException::withMessages([
                'identifier' => ['Enter a valid email address.'],
            ]);
        }

        return $email;
    }

    private function deliver(string $type, string $identifier, string $otpCode): void
    {
        if ($type === SecuritySettings::REGISTRATION_FLOW_PHONE) {
            $this->smsSender->send($identifier, "Your TsadaBet verification code is {$otpCode}. It expires in 5 minutes.");

            return;
        }

        $delivery = $this->emailProviderService->resolveVerificationMailer();
        $mailer = $delivery['mailer'];
        $resendApiKey = $delivery['resend_api_key'];

        if ($mailer === 'resend' && is_string($resendApiKey) && $resendApiKey !== '') {
            config(['services.resend.key' => $resendApiKey]);
        }

        Notification::route('mail', $identifier)
            ->notify(new PlayerPasswordlessOtpNotification($otpCode, $mailer));
    }

    private function deliverSafely(string $type, string $identifier, string $otpCode): void
    {
        try {
            $this->deliver($type, $identifier, $otpCode);
        } catch (Throwable $exception) {
            Log::error('Unable to deliver player passwordless authentication code.', [
                'identifier_type' => $type,
                'exception' => $exception,
            ]);

            throw new ServiceUnavailableHttpException(
                null,
                'Authentication codes are temporarily unavailable. Please try again later.',
                $exception,
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $challengeId): array
    {
        $payload = Cache::get($this->cacheKey($challengeId));

        if (! is_array($payload) || (int) ($payload['expires_at'] ?? 0) < now()->timestamp) {
            Cache::forget($this->cacheKey($challengeId));

            throw ValidationException::withMessages([
                'challenge_id' => ['The verification challenge is invalid or expired.'],
            ]);
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function store(string $challengeId, array $payload): void
    {
        $expiresAt = CarbonImmutable::createFromTimestamp((int) $payload['expires_at']);
        $ttlSeconds = max(1, now()->diffInSeconds($expiresAt, false));

        Cache::put($this->cacheKey($challengeId), $payload, now()->addSeconds($ttlSeconds));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function challengeResponse(string $challengeId, array $payload): array
    {
        return [
            'challenge_id' => $challengeId,
            'identifier_type' => $payload['type'],
            'intent' => $payload['intent'],
            'masked_identifier' => $this->mask((string) $payload['type'], (string) $payload['identifier']),
            'otp_expires_in_seconds' => $this->ttlMinutes() * 60,
            'resend_available_in_seconds' => $this->resendCooldownSeconds(),
        ];
    }

    private function mask(string $type, string $identifier): string
    {
        if ($type === SecuritySettings::REGISTRATION_FLOW_PHONE) {
            return substr($identifier, 0, 7).'***'.substr($identifier, -4);
        }

        [$local, $domain] = explode('@', $identifier, 2);

        return mb_substr($local, 0, 1).'***@'.$domain;
    }

    private function cacheKey(string $challengeId): string
    {
        return 'player_passwordless_auth:'.$challengeId;
    }

    private function startRateLimitKey(string $type, string $identifier): string
    {
        return 'player_passwordless_auth_start:'.hash('sha256', $type.'|'.$identifier);
    }

    private function generateOtpCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private function ttlMinutes(): int
    {
        return max(1, (int) config('auth.player_passwordless_otp_ttl_minutes', 5));
    }

    private function resendCooldownSeconds(): int
    {
        return max(1, (int) config('auth.player_passwordless_otp_resend_cooldown_seconds', 30));
    }

    private function resendLimit(): int
    {
        return max(1, (int) config('auth.player_passwordless_otp_resend_limit', 5));
    }

    private function maxAttempts(): int
    {
        return max(1, (int) config('auth.player_passwordless_otp_max_attempts', 5));
    }

    private function startLimitPerHour(): int
    {
        return max(1, (int) config('auth.player_passwordless_otp_start_limit_per_hour', 5));
    }
}
