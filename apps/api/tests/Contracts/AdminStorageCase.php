<?php

namespace Tests\Contracts;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

abstract class AdminStorageCase extends AdminReferenceWriteCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::statement('CREATE TABLE media_objects (path text PRIMARY KEY, content text NOT NULL)');
        Storage::fake('s3', ['url' => 'https://assets.example.test']);
    }

    protected function storeObject(string $path, string $content): void
    {
        if (getenv('WRITE_TEST_TARGET') === 'go') {
            DB::table('media_objects')->insert(['path' => $path, 'content' => base64_encode($content)]);
        } else {
            Storage::disk('s3')->put($path, $content);
        }
    }

    protected function storedPaths(): array
    {
        $paths = getenv('WRITE_TEST_TARGET') === 'go'
            ? DB::table('media_objects')->pluck('path')->all()
            : Storage::disk('s3')->allFiles();
        sort($paths);

        return $paths;
    }
}
