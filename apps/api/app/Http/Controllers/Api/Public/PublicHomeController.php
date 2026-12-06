<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\HomeResource;
use App\Models\Category;
use App\Models\Publisher;
use App\Settings\LobbySettings;

class PublicHomeController extends Controller
{
    public function home(): HomeResource
    {
        $lobbySettings = app(LobbySettings::class);

        $categories = Category::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->limit($lobbySettings->category_rows_count)
            ->with([
                'games' => fn ($query) => $query
                    ->with(['publisher', 'currencies', 'images.variants'])
                    ->where('games.is_active', true)
                    ->orderBy('name'),
            ])
            ->get();

        $categories->each(function (Category $category) use ($lobbySettings): void {
            $category->setRelation(
                'games',
                $category->games
                    ->take($lobbySettings->category_row_games_limit)
                    ->values(),
            );
        });

        $publishers = Publisher::query()
            ->orderBy('name')
            ->limit($lobbySettings->publishers_menu_limit)
            ->get();

        return new HomeResource([
            'categories' => $categories,
            'publishers' => $publishers,
        ]);
    }
}
