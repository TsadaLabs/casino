<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('general.name', 'Tsada Casino');
    }

    public function down(): void
    {
        $this->migrator->delete('general.name');
    }
};
