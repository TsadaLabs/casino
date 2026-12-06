<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class LobbySettings extends Settings
{
    public int $category_rows_count;

    public int $categories_menu_limit;

    public int $category_row_games_limit;

    public int $categories_menu_order;

    public int $publishers_menu_limit;

    public int $publishers_menu_order;

    public static function group(): string
    {
        return 'lobby';
    }
}