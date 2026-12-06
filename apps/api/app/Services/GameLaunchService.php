<?php

namespace App\Services;

use App\Models\Currency;
use App\Models\Game;
use App\Models\SlotegratorGame;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class GameLaunchService
{
    public function __construct(private readonly SlotegratorGameLauncher $slotegratorGameLauncher)
    {
    }

    /**
     * @param array<string, mixed> $options
     */
    public function createPlayerLaunchUrl(
        Game $game,
        ?User $user,
        Currency $currency,
        string $sessionType,
        int $sessionId,
        array $options = [],
    ): string {
        if ($sessionType !== 'demo' && ! $user) {
            throw ValidationException::withMessages([
                'session_type' => ['Only demo sessions can be launched without an authenticated user.'],
            ]);
        }

        $slotegratorGame = SlotegratorGame::query()
            ->where('game_id', $game->id)
            ->where('is_active', true)
            ->orderByDesc('id')
            ->first();

        if (! $slotegratorGame) {
            throw ValidationException::withMessages([
                'game_id' => ['Selected game is not linked to an active game provider.'],
            ]);
        }

        return $this->slotegratorGameLauncher->launchForPlayer(
            slotegratorGame: $slotegratorGame,
            user: $user,
            currency: $currency,
            sessionType: $sessionType,
            sessionId: $sessionId,
            options: $options,
        );
    }
}
