<?php

namespace App\Services;

use App\Exceptions\ProviderLaunchException;
use App\Models\Currency;
use App\Models\Provider;
use App\Models\SlotegratorGame;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class SlotegratorGameLauncher
{
    public function __construct(private readonly SlotegratorApiClient $client)
    {
    }

    /**
     * @param array<string, mixed> $options
     */
    public function launchForPlayer(
        SlotegratorGame $slotegratorGame,
        ?User $user,
        Currency $currency,
        string $sessionType,
        int $sessionId,
        array $options = [],
    ): string {
        $provider = Provider::query()
            ->where('slug', 'slotegrator')
            ->where('type', Provider::TYPE_GAME)
            ->where('is_active', true)
            ->first();

        if (! $provider || ! is_array($provider->config) || ! is_array($provider->config['slotegrator'] ?? null)) {
            throw ValidationException::withMessages([
                'game_id' => ['Slotegrator provider config is not available.'],
            ]);
        }

        $providerConfig = $provider->config['slotegrator'];
        $gameUuid = trim((string) $slotegratorGame->uuid);

        if ($gameUuid === '') {
            throw ValidationException::withMessages([
                'game_id' => ['Selected game does not have a valid Slotegrator UUID.'],
            ]);
        }

        $device = (string) ($options['device'] ?? 'desktop');
        $language = (string) ($options['language'] ?? 'en');
        $returnUrl = trim((string) ($options['return_url'] ?? ''));

        $payload = [
            'game_uuid' => $gameUuid,
            'device' => $device,
            'language' => $language,
            'session_id' => (string) $sessionId,
            'return_url' => $returnUrl,
        ];

        if ($sessionType === 'demo') {
            try {
                $response = $this->client->initDemoGame($providerConfig, $payload);
            } catch (RuntimeException $exception) {
                throw $this->mapLaunchException($exception);
            }
        } else {
            if (! $user) {
                throw ValidationException::withMessages([
                    'session_type' => ['Only demo sessions can be launched without an authenticated user.'],
                ]);
            }

            try {
                $response = $this->client->initGame($providerConfig, array_filter([
                    ...$payload,
                    'player_id' => (string) $user->id,
                    'player_name' => 'player-'.$user->id,
                    'currency' => $currency->code,
                    'email' => $user->email,
                ], static fn (mixed $value): bool => $value !== null && $value !== ''));
            } catch (RuntimeException $exception) {
                throw $this->mapLaunchException($exception);
            }
        }

        $url = Arr::get($response, 'url');

        if (! is_string($url) || trim($url) === '') {
            throw new RuntimeException('Slotegrator launch response does not contain a valid url field.');
        }

        return $url;
    }

    private function mapLaunchException(RuntimeException $exception): ProviderLaunchException
    {
        $message = mb_strtolower($exception->getMessage());

        if (str_contains($message, 'provider is not enabled for your contract')) {
            return new ProviderLaunchException(
                errorCode: 'provider_contract_not_enabled',
                httpStatus: 422,
                userMessage: 'This game provider is not enabled for your contract.',
                logLevel: 'warning',
                message: 'Slotegrator provider is not enabled for this contract.',
                previous: $exception,
            );
        }

        if (str_contains($message, 'timed out')) {
            return new ProviderLaunchException(
                errorCode: 'provider_timeout',
                httpStatus: 502,
                userMessage: 'Game provider did not respond in time.',
                logLevel: 'error',
                message: 'Slotegrator launch request timed out.',
                previous: $exception,
            );
        }

        if (str_contains($message, 'status=401') || str_contains($message, 'status=403')) {
            return new ProviderLaunchException(
                errorCode: 'provider_auth_failed',
                httpStatus: 502,
                userMessage: 'Game provider authentication failed.',
                logLevel: 'error',
                message: 'Slotegrator launch authentication failed.',
                previous: $exception,
            );
        }

        return new ProviderLaunchException(
            errorCode: 'provider_launch_failed',
            httpStatus: 502,
            userMessage: 'Unable to initialize game session with provider.',
            logLevel: 'error',
            message: 'Slotegrator launch request failed.',
            previous: $exception,
        );
    }
}
