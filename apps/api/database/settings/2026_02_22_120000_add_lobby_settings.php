<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('lobby.category_rows_count', 10);
        $this->migrator->add('lobby.categories_menu_limit', 10);
        $this->migrator->add('lobby.category_row_games_limit', 20);
        $this->migrator->add('lobby.categories_menu_order', 1);
        $this->migrator->add('lobby.publishers_menu_limit', 10);
        $this->migrator->add('lobby.publishers_menu_order', 3);
    }

    public function down(): void
    {
        $this->migrator->delete('lobby.publishers_menu_order');
        $this->migrator->delete('lobby.publishers_menu_limit');
        $this->migrator->delete('lobby.categories_menu_order');
        $this->migrator->delete('lobby.category_row_games_limit');
        $this->migrator->delete('lobby.categories_menu_limit');
        $this->migrator->delete('lobby.category_rows_count');
    }
};