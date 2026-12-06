<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Game;
use App\Models\Publisher;
use App\Services\GameImageService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class GameSeeder extends Seeder
{
    public function run(GameImageService $gameImages): void
    {
        if (Category::count() === 0) {
            $this->call(CategorySeeder::class);
        }

        if (Publisher::count() === 0) {
            $this->call(PublisherSeeder::class);
        }

        $games = [
            ['name' => 'Sugar Rush', 'provider' => 'Pragmatic Play', 'categories' => ['Casino', 'Slots']],
            ['name' => 'Sweet Bonanza', 'provider' => 'Pragmatic Play', 'categories' => ['Casino', 'Slots']],
            ['name' => 'Gates of Olympus', 'provider' => 'Pragmatic Play', 'categories' => ['Casino', 'Slots']],
            ['name' => 'Wanted Dead or a Wild', 'provider' => 'Hacksaw', 'categories' => ['Casino', 'Slots']],
            ['name' => 'Big Bass Bonanza', 'provider' => 'Pragmatic Play', 'categories' => ['Casino', 'Slots']],
            ['name' => 'Chaos Crew 2', 'provider' => 'Hacksaw', 'categories' => ['Casino', 'Slots']],
            ['name' => 'Zeus vs Hades', 'provider' => 'Pragmatic Play', 'categories' => ['Casino', 'Slots']],
            ['name' => 'Book of Shadows', 'provider' => 'NetEnt', 'categories' => ['Casino', 'Slots']],
            ['name' => 'Cash Crew', 'provider' => 'Nolimit City', 'categories' => ['Casino', 'Slots']],
            ['name' => 'Lightning Dice', 'provider' => 'Evolution', 'categories' => ['Live Casino', 'Table Games']],
            ['name' => 'Crazy Time', 'provider' => 'Evolution', 'categories' => ['Live Casino', 'Game Shows']],
            ['name' => 'Blackjack A', 'provider' => 'Evolution', 'categories' => ['Live Casino', 'Table Games']],
            ['name' => 'Mega Roulette', 'provider' => 'Evolution', 'categories' => ['Live Casino', 'Table Games']],
            ['name' => 'Dream Catcher', 'provider' => 'Evolution', 'categories' => ['Live Casino', 'Game Shows']],
            ['name' => 'Monopoly Live', 'provider' => 'Evolution', 'categories' => ['Live Casino', 'Game Shows']],
        ];

        foreach ($games as $item) {
            $publisher = Publisher::where('slug', Str::slug($item['provider']))->first();

            if (! $publisher) {
                continue;
            }

            $game = Game::updateOrCreate(
                ['slug' => Str::slug($item['name'])],
                [
                    'publisher_id' => $publisher->id,
                    'name' => $item['name'],
                ]
            );

            $gameImages->setPrimaryUrl($game, '/images/games/'.Str::slug($item['name']).'.jpg');

            $categoryIds = Category::query()
                ->whereIn('slug', collect($item['categories'])->map(fn (string $name) => Str::slug($name))->all())
                ->pluck('id')
                ->all();

            $game->categories()->sync($categoryIds);
        }

        $targetCount = 1000;
        $missing = $targetCount - Game::count();

        if ($missing <= 0) {
            return;
        }

        $publisherIds = Publisher::query()->pluck('id')->all();
        $allCategoryIds = Category::query()->pluck('id')->all();

        if (empty($publisherIds) || empty($allCategoryIds)) {
            return;
        }

        $generatedGames = Game::factory()
            ->withImage()
            ->count($missing)
            ->state(fn () => [
                'publisher_id' => $publisherIds[array_rand($publisherIds)],
            ])
            ->create();

        foreach ($generatedGames as $generatedGame) {
            shuffle($allCategoryIds);
            $generatedGame->categories()->sync(array_slice($allCategoryIds, 0, random_int(1, 3)));
        }
    }
}
