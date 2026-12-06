<?php

namespace Database\Seeders;

use App\Models\Publisher;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class PublisherSeeder extends Seeder
{
    public function run(): void
    {
        $publishers = [
            'Pragmatic Play',
            'Evolution',
            'Hacksaw',
            'NetEnt',
            "Play'n GO",
            'Nolimit City',
        ];

        foreach ($publishers as $name) {
            Publisher::updateOrCreate(
                ['slug' => Str::slug($name)],
                [
                    'name' => $name,
                    'image_url' => '/images/publishers/'.Str::slug($name).'.jpg',
                ]
            );
        }

        $targetCount = 1000;
        $missing = $targetCount - Publisher::count();

        if ($missing > 0) {
            Publisher::factory()->count($missing)->create();
        }
    }
}
