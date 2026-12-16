<?php

namespace Tests\Contracts;

use Illuminate\Support\Facades\DB;

abstract class AdminProviderRequestCase extends AdminReferenceWriteCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::statement('CREATE TABLE contract_responses (path text PRIMARY KEY, status integer NOT NULL, body json NOT NULL, calls integer NOT NULL DEFAULT 0)');
    }

    protected function respond(string $path, array $body, int $status = 200): void
    {
        DB::table('contract_responses')->updateOrInsert(['path' => $path], [
            'status' => $status, 'body' => json_encode($body, JSON_THROW_ON_ERROR),
        ]);
    }

    protected function calls(): array
    {
        return DB::table('contract_responses')->orderBy('path')->pluck('calls', 'path')->all();
    }
}
