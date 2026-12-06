<?php

namespace App\Http\Controllers\Api\Player;

use App\Exceptions\ProviderLaunchException;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Game;
use App\Models\Session;
use App\Models\Wallet;
use App\Services\GameLaunchService;
use App\Support\Events\EventRecorder;
use App\Support\Events\EventType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PlayerSessionController extends Controller
{
    public function create(Request $request, GameLaunchService $gameLaunchService, EventRecorder $eventRecorder): JsonResponse
    {
        $validated = $request->validate([
            'game_id' => ['required', 'integer', 'exists:games,id'],
            'currency_id' => ['required', 'integer', 'exists:currencies,id'],
            'session_type' => ['required', 'string', Rule::in(['real', 'demo'])],
            'device' => ['nullable', 'string', Rule::in(['desktop', 'mobile'])],
            'language' => ['nullable', 'string', 'max:16'],
            'return_url' => ['nullable', 'url', 'max:2048'],
        ]);

        $game = Game::query()
            ->with('currencies:id')
            ->where('is_active', true)
            ->findOrFail((int) $validated['game_id']);

        $currency = Currency::query()->findOrFail((int) $validated['currency_id']);

        if (!$currency->is_enabled) {
            throw ValidationException::withMessages([
                'currency_id' => ['Selected currency is disabled.'],
            ]);
        }

        $isCurrencyAvailableForGame = $game->currencies->contains(static fn (Currency $item): bool => (int) $item->id === (int) $currency->id);

        if (!$isCurrencyAvailableForGame) {
            throw ValidationException::withMessages([
                'currency_id' => ['Selected currency is not available for this game.'],
            ]);
        }

        if ($validated['session_type'] === 'real') {
            $user = $request->user();

            $hasFundsWallet = Wallet::query()
                ->where('user_id', $user->id)
                ->where('currency_id', $currency->id)
                ->where('type', Wallet::TYPE_FUNDS)
                ->exists();

            if (!$hasFundsWallet) {
                throw ValidationException::withMessages([
                    'currency_id' => ['User has no funds wallet for selected currency.'],
                ]);
            }
        }

        $player = $request->user();
        $session = Session::query()->create([
            'user_id' => $player->id,
            'game_id' => $game->id,
            'currency_id' => $currency->id,
            'session_type' => $validated['session_type'],
            'redirect_url' => '',
            'status' => Session::STATUS_PENDING,
        ]);
        $sessionId = (int) $session->id;

        try {
            $redirectUrl = $gameLaunchService->createPlayerLaunchUrl(
                game: $game,
                user: $player,
                currency: $currency,
                sessionType: $validated['session_type'],
                sessionId: $sessionId,
                options: [
                    'device' => $validated['device'] ?? 'desktop',
                    'language' => $validated['language'] ?? 'en',
                    'return_url' => $validated['return_url'] ?? '',
                ],
            );
        } catch (ProviderLaunchException $exception) {
            $incidentId = (string) Str::uuid();
            $context = [
                'incident_id' => $incidentId,
                'provider' => 'slotegrator',
                'error_code' => $exception->errorCode(),
                'game_id' => $game->id,
                'currency_id' => $currency->id,
                'currency_code' => $currency->code,
                'session_type' => $validated['session_type'],
                'session_id' => $sessionId,
                'user_id' => $player->id,
                'device' => $validated['device'] ?? 'desktop',
                'language' => $validated['language'] ?? 'en',
            ];

            if ($exception->logLevel() === 'warning') {
                Log::warning('game_launch.provider_failure', $context);
            } else {
                Log::error('game_launch.provider_failure', $context + [
                    'exception_message' => $exception->getMessage(),
                ]);
            }

            $eventRecorder->record(EventType::GAME_LAUNCH_PROVIDER_FAILURE, [
                'user_id' => $player->id,
                'incident_id' => $incidentId,
                'error_code' => $exception->errorCode(),
                'provider_name' => 'slotegrator',
                'source' => 'player_session_controller',
                'event_details' => $context,
            ]);

            $eventRecorder->record(EventType::GAME_LAUNCH_FAILED, [
                'user_id' => $player->id,
                'incident_id' => $incidentId,
                'error_code' => $exception->errorCode(),
                'provider_name' => 'slotegrator',
                'source' => 'player_session_controller',
                'event_details' => $context + [
                    'failure_type' => 'provider',
                ],
            ]);

            $this->reportToSentry(
                exception: $exception,
                context: $context + ['incident_id' => $incidentId],
                errorCode: $exception->errorCode(),
            );

            $session->forceFill([
                'status' => Session::STATUS_FAILED,
                'error_code' => $exception->errorCode(),
                'failed_at' => now(),
            ])->save();

            return response()->json([
                'message' => $exception->userMessage(),
                'error_code' => $exception->errorCode(),
                'error_id' => $incidentId,
            ], $exception->httpStatus());
        } catch (RuntimeException $exception) {
            $incidentId = (string) Str::uuid();

            Log::error('game_launch.unclassified_runtime_failure', [
                'incident_id' => $incidentId,
                'provider' => 'slotegrator',
                'game_id' => $game->id,
                'currency_id' => $currency->id,
                'session_type' => $validated['session_type'],
                'session_id' => $sessionId,
                'user_id' => $player->id,
                'exception_message' => $exception->getMessage(),
            ]);

            $eventRecorder->record(EventType::GAME_LAUNCH_RUNTIME_FAILURE, [
                'user_id' => $player->id,
                'incident_id' => $incidentId,
                'error_code' => 'provider_launch_failed',
                'provider_name' => 'slotegrator',
                'source' => 'player_session_controller',
                'event_details' => [
                    'game_id' => $game->id,
                    'currency_id' => $currency->id,
                    'session_type' => $validated['session_type'],
                    'session_id' => $sessionId,
                    'exception_message' => $exception->getMessage(),
                ],
            ]);

            $eventRecorder->record(EventType::GAME_LAUNCH_FAILED, [
                'user_id' => $player->id,
                'incident_id' => $incidentId,
                'error_code' => 'provider_launch_failed',
                'provider_name' => 'slotegrator',
                'source' => 'player_session_controller',
                'event_details' => [
                    'game_id' => $game->id,
                    'currency_id' => $currency->id,
                    'session_type' => $validated['session_type'],
                    'session_id' => $sessionId,
                    'failure_type' => 'runtime',
                    'exception_message' => $exception->getMessage(),
                ],
            ]);

            $this->reportToSentry(
                exception: $exception,
                context: [
                    'incident_id' => $incidentId,
                    'provider' => 'slotegrator',
                    'session_type' => $validated['session_type'],
                ],
                errorCode: 'provider_launch_failed',
            );

            $session->forceFill([
                'status' => Session::STATUS_FAILED,
                'error_code' => 'provider_launch_failed',
                'failed_at' => now(),
            ])->save();

            return response()->json([
                'message' => 'Unable to initialize game session with provider.',
                'error_code' => 'provider_launch_failed',
                'error_id' => $incidentId,
            ], 502);
        }

        $session->forceFill([
            'redirect_url' => $redirectUrl,
            'status' => Session::STATUS_SUCCESS,
            'error_code' => null,
            'failed_at' => null,
        ])->save();

        $eventRecorder->record(EventType::GAME_LAUNCH_SUCCESS, [
            'user_id' => $player->id,
            'provider_name' => 'slotegrator',
            'source' => 'player_session_controller',
            'event_details' => [
                'game_id' => $game->id,
                'currency_id' => $currency->id,
                'session_type' => $validated['session_type'],
                'session_id' => $sessionId,
                'device' => $validated['device'] ?? 'desktop',
                'language' => $validated['language'] ?? 'en',
            ],
        ]);

        return response()->json([
            'data' => [
                'redirect_url' => $redirectUrl,
            ],
        ], 201);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function reportToSentry(RuntimeException $exception, array $context, string $errorCode): void
    {
        if (! app()->bound('sentry')) {
            return;
        }

        $sentry = app('sentry');

        if (! method_exists($sentry, 'withScope') || ! method_exists($sentry, 'captureException')) {
            return;
        }

        $sentry->withScope(function ($scope) use ($context, $exception, $errorCode): void {
            if (method_exists($scope, 'setTag')) {
                $scope->setTag('feature', 'game-launch');
                $scope->setTag('provider', 'slotegrator');
                $scope->setTag('error_code', $errorCode);
            }

            if (method_exists($scope, 'setFingerprint')) {
                $scope->setFingerprint(['game-launch', 'slotegrator', $errorCode]);
            }

            if (method_exists($scope, 'setContext')) {
                $scope->setContext('game_launch_incident', $context);
            }
        });

        $sentry->captureException($exception);
    }
}
