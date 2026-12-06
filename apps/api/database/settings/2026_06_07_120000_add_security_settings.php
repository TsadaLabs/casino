<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        if (! $this->migrator->exists('security.require_player_email_verification')) {
            $this->migrator->add('security.require_player_email_verification', false);
        }
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('security.require_player_email_verification');
    }
};
