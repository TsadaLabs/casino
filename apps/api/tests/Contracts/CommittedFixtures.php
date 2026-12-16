<?php

namespace Tests\Contracts;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use RuntimeException;

trait CommittedFixtures
{
    protected function beforeRefreshingDatabase(): void
    {
        if (! in_array(getenv('WRITE_TEST_TARGET'), ['laravel', 'go'], true) || ! app()->environment('testing')) {
            throw new RuntimeException('Use the isolated write contract wrapper.');
        }
        foreach (['pgsql' => 'tsada_test', 'slotegrator' => 'tsada_test_slotegrator'] as $name => $db) {
            $connection = DB::connection($name);
            if ($connection->getConfig('host') !== 'postgres-test' || $connection->getDatabaseName() !== $db) {
                throw new RuntimeException('Unexpected write contract database.');
            }
        }
        RefreshDatabaseState::$migrated = false;
    }

    public function beginDatabaseTransaction(): void
    {
        // Each case uses fresh schemas. The simulator and both implementations
        // must see the committed fixtures, including the pending session.
        RefreshDatabaseState::$migrated = false;
    }

    protected function recordResults(string $case, array $fields): void
    {
        foreach ($fields as $field => $value) {
            $sort = function ($item) use (&$sort) {
                if (! is_array($item)) {
                    return $item;
                }
                if (! array_is_list($item)) {
                    ksort($item);
                }

                return array_map($sort, $item);
            };
            $digest = hash('sha256', json_encode($sort($value), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
            file_put_contents('/tmp/write-contract.digest', "$case $field $digest\n", FILE_APPEND | LOCK_EX);
        }
    }
}
