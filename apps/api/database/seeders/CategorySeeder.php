<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            'Casino',
            'Live Casino',
            'Slots',
            'Table Games',
            'Game Shows',
            'Jackpots',
        ];

        foreach ($categories as $name) {
            Category::updateOrCreate(
                ['slug' => Str::slug($name)],
                [
                    'name' => $name,
                    'image_url' => '/images/categories/'.Str::slug($name).'.jpg',
                ]
            );
        }

        $targetCount = 1000;
        $missing = $targetCount - Category::count();

        if ($missing > 0) {
            Category::factory()->count($missing)->create();
        }
    }
}
