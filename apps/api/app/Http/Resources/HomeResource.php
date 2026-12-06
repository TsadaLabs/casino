<?php

namespace App\Http\Resources;

use App\Settings\GeneralSettings;
use App\Settings\LobbySettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HomeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $generalSettings = app(GeneralSettings::class);
        $lobbySettings = app(LobbySettings::class);

        return [
            'categories' => CategoryResource::collection($this->resource['categories']),
            'publishers' => PublisherResource::collection($this->resource['publishers']),
            'settings' => [
                'general' => [
                    'name' => $generalSettings->name,
                    'horizontal_logo_url' => $generalSettings->horizontal_logo_url,
                    'square_logo_url' => $generalSettings->square_logo_url,
                ],
                'lobby' => [
                    'category_rows_count' => $lobbySettings->category_rows_count,
                    'categories_menu_limit' => $lobbySettings->categories_menu_limit,
                    'category_row_games_limit' => $lobbySettings->category_row_games_limit,
                    'categories_menu_order' => $lobbySettings->categories_menu_order,
                    'publishers_menu_limit' => $lobbySettings->publishers_menu_limit,
                    'publishers_menu_order' => $lobbySettings->publishers_menu_order,
                ],
            ],
        ];
    }
}
