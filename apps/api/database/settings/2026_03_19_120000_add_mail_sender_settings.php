<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        if (! $this->migrator->exists('mail_sender.domain')) {
            $this->migrator->add('mail_sender.domain', 'example.com');
        }

        if (! $this->migrator->exists('mail_sender.local_part')) {
            $this->migrator->add('mail_sender.local_part', 'no-reply');
        }

        if (! $this->migrator->exists('mail_sender.display_name')) {
            $this->migrator->add('mail_sender.display_name', 'Example');
        }
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('mail_sender.display_name');
        $this->migrator->deleteIfExists('mail_sender.local_part');
        $this->migrator->deleteIfExists('mail_sender.domain');
    }
};
