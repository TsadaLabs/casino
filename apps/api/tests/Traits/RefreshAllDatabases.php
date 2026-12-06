<?php

namespace Tests\Traits;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use RuntimeException;

trait RefreshAllDatabases
{
    use RefreshDatabase;

    /**
     * Keep transactions open on every DB connection touched by tests.
     *
     * @var array<int, string>
     */
    protected array $connectionsToTransact = [
        'pgsql',
        'slotegrator',
    ];

    /**
     * Refresh all relevant test databases before first test run.
     */
    protected function refreshTestDatabase(): void
    {
        if (!RefreshDatabaseState::$migrated) {
            $this->guardTestDatabases();

            // Keep slotegrator schema clean before running global migrations.
            $this->artisan('db:wipe', [
                '--database' => 'slotegrator',
                '--drop-views' => true,
                '--drop-types' => true,
                '--force' => true,
            ]);

            $this->artisan('migrate:fresh', $this->migrateFreshUsing());

            $this->app[Kernel::class]->setArtisan(null);

            RefreshDatabaseState::$migrated = true;
        }

        $this->beginDatabaseTransaction();
    }

    private function guardTestDatabases(): void
    {
        $appEnv = (string) app()->environment();

        if ($appEnv !== 'testing') {
            throw new RuntimeException("Refusing to refresh databases outside testing environment. APP_ENV={$appEnv}");
        }
    }
}
