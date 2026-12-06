<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('general.horizontal_logo_url', null);
        $this->migrator->add('general.square_logo_url', null);
    }

    public function down(): void
    {
        $this->migrator->delete('general.horizontal_logo_url');
        $this->migrator->delete('general.square_logo_url');
    }
};
