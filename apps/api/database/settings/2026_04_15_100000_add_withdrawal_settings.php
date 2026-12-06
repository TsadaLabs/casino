<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        if (! $this->migrator->exists('withdrawal.manual_approval_enabled')) {
            $this->migrator->add('withdrawal.manual_approval_enabled', false);
        }

        if (! $this->migrator->exists('withdrawal.manual_approval_threshold_minor')) {
            $this->migrator->add('withdrawal.manual_approval_threshold_minor', 0);
        }
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('withdrawal.manual_approval_threshold_minor');
        $this->migrator->deleteIfExists('withdrawal.manual_approval_enabled');
    }
};
