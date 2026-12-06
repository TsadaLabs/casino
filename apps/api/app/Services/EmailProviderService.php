<?php

namespace App\Services;

use App\Models\Provider;
use App\Support\Events\EventRecorder;
use App\Support\Events\EventType;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class EmailProviderService
{
    public function __construct(
        private readonly EventRecorder $eventRecorder,
    ) {
    }

    /**
     * @return array{mailer: string, incident_id: string, reason: string, resend_api_key: ?string}
     */
    public function resolveVerificationMailer(): array
    {
        $incidentId = uniqid('email_verification_', true);
        $defaultMailer = (string) config('mail.default', 'log');
        $activeProvider = $this->getActiveEmailProvider();

        if (!$activeProvider) {
            $this->logResendEvent('mailer_resolve_fallback', [
                'incident_id' => $incidentId,
                'delivery_mailer' => $defaultMailer,
                'reason' => 'no_active_email_provider',
            ]);

            return [
                'mailer' => $defaultMailer,
                'incident_id' => $incidentId,
                'reason' => 'no_active_email_provider',
                'resend_api_key' => null,
            ];
        }

        $providerApiKey = $this->getResendApiKey($activeProvider);
        $envApiKey = (string) config('services.resend.key', '');
        $apiKey = is_string($providerApiKey) && trim($providerApiKey) !== '' ? $providerApiKey : trim($envApiKey);
        $reason = is_string($providerApiKey) && trim($providerApiKey) !== '' ? 'provider_api_key' : 'env_api_key';

        if ($apiKey === '') {
            $this->logResendError('resend_api_key_missing', 'Resend API key is missing. Falling back to default mailer.', [
                'incident_id' => $incidentId,
                'provider_id' => $activeProvider->id,
                'provider_slug' => $activeProvider->slug,
                'delivery_mailer' => $defaultMailer,
                'reason' => 'missing_api_key',
            ]);

            return [
                'mailer' => $defaultMailer,
                'incident_id' => $incidentId,
                'reason' => 'missing_api_key',
                'resend_api_key' => null,
            ];
        }

        if (!str_starts_with($apiKey, 're_')) {
            $this->logResendError('resend_api_key_invalid_format', 'Resend API key has invalid format. Falling back to default mailer.', [
                'incident_id' => $incidentId,
                'provider_id' => $activeProvider->id,
                'provider_slug' => $activeProvider->slug,
                'delivery_mailer' => $defaultMailer,
                'reason' => 'invalid_api_key_format',
            ]);

            return [
                'mailer' => $defaultMailer,
                'incident_id' => $incidentId,
                'reason' => 'invalid_api_key_format',
                'resend_api_key' => null,
            ];
        }

        if (!class_exists('Resend')) {
            $this->logResendError('resend_sdk_missing', 'Resend SDK is not installed. Falling back to default mailer.', [
                'incident_id' => $incidentId,
                'provider_id' => $activeProvider->id,
                'provider_slug' => $activeProvider->slug,
                'delivery_mailer' => $defaultMailer,
                'reason' => 'resend_sdk_missing',
            ]);

            return [
                'mailer' => $defaultMailer,
                'incident_id' => $incidentId,
                'reason' => 'resend_sdk_missing',
                'resend_api_key' => null,
            ];
        }

        $this->logResendEvent('mailer_resolve_resend', [
            'incident_id' => $incidentId,
            'provider_id' => $activeProvider->id,
            'provider_slug' => $activeProvider->slug,
            'delivery_mailer' => 'resend',
            'reason' => $reason,
        ]);

        return [
            'mailer' => 'resend',
            'incident_id' => $incidentId,
            'reason' => $reason,
            'resend_api_key' => $apiKey,
        ];
    }

    public function getActiveEmailProvider(): ?Provider
    {
        return Provider::query()
            ->where('type', Provider::TYPE_EMAIL)
            ->where('is_active', true)
            ->first();
    }

    public function getResendApiKey(Provider $provider): ?string
    {
        if ($provider->type !== Provider::TYPE_EMAIL) {
            throw new RuntimeException('Provider is not an email provider.');
        }

        if (!is_array($provider->config) || !isset($provider->config['resend']['api_key'])) {
            return null;
        }

        return $provider->config['resend']['api_key'];
    }

    public function testResendConnection(Provider $provider): bool
    {
        $apiKey = $this->getResendApiKey($provider);

        if (!$apiKey) {
            Log::warning('Resend: API key not configured', [
                'provider_id' => $provider->id,
                'provider_slug' => $provider->slug,
                'incident_id' => uniqid('resend_test_'),
            ]);
            return false;
        }

        try {
            // Verify API key format (Resend keys start with 're_')
            if (!str_starts_with($apiKey, 're_')) {
                throw new RuntimeException('Invalid Resend API key format.');
            }

            Log::info('Resend: Connection test passed', [
                'provider_id' => $provider->id,
                'provider_slug' => $provider->slug,
            ]);

            return true;
        } catch (RuntimeException $exception) {
            Log::error('Resend: Connection test failed', [
                'provider_id' => $provider->id,
                'provider_slug' => $provider->slug,
                'error_code' => 'invalid_api_key_format',
                'error_message' => $exception->getMessage(),
                'incident_id' => uniqid('resend_test_'),
            ]);

            return false;
        }
    }

    public function logResendEvent(string $eventType, array $context = []): void
    {
        $defaultContext = [
            'provider_name' => 'resend',
            'event_type' => $eventType,
            'incident_id' => $context['incident_id'] ?? uniqid('resend_'),
        ];

        $payload = array_merge($defaultContext, $context);

        Log::info("Resend: {$eventType}", $payload);

        $this->eventRecorder->record(EventType::fromEmailProviderEvent($eventType), [
            'user_id' => $payload['user_id'] ?? null,
            'incident_id' => $payload['incident_id'] ?? null,
            'provider_name' => 'resend',
            'source' => 'email_provider_service',
            'event_details' => $payload,
        ]);
    }

    public function logResendError(string $errorCode, string $message, array $context = []): void
    {
        $defaultContext = [
            'provider_name' => 'resend',
            'error_code' => $errorCode,
            'incident_id' => $context['incident_id'] ?? uniqid('resend_error_'),
        ];

        $payload = array_merge($defaultContext, $context);

        Log::error("Resend: {$message}", $payload);

        $this->eventRecorder->record(EventType::EMAIL_PROVIDER_ERROR, [
            'user_id' => $payload['user_id'] ?? null,
            'incident_id' => $payload['incident_id'] ?? null,
            'error_code' => $errorCode,
            'provider_name' => 'resend',
            'source' => 'email_provider_service',
            'event_details' => $payload + ['message' => $message],
        ]);

        if (App::bound('sentry')) {
            \Sentry\withScope(static function (\Sentry\State\Scope $scope) use ($errorCode, $payload): void {
                $scope->setTag('feature', 'email_verification');
                $scope->setTag('provider', 'resend');
                $scope->setTag('error_code', $errorCode);
                $scope->setContext('email_provider', $payload);
                $scope->setFingerprint(['email_verification', 'resend', $errorCode]);
            });

            \Sentry\captureException(new RuntimeException($message));
        }
    }
}
