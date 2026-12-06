<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        if (! $this->migrator->exists('security.registration_flow')) {
            $this->migrator->add('security.registration_flow', 'email');
        }
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('security.registration_flow');
    }
};
