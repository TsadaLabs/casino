<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\GameResource;
use App\Models\Game;

class PublicGameController extends Controller
{
    public function show(string $slug): GameResource
    {
        $game = Game::query()
            ->with(['publisher', 'currencies', 'categories', 'images.variants'])
            ->where('is_active', true)
            ->where('slug', $slug)
            ->firstOrFail();

        return new GameResource($game);
    }
}
