<?php

namespace Database\Factories;

use App\Models\Game;
use App\Models\Publisher;
use App\Services\GameImageService;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Game>
 */
class GameFactory extends Factory
{
    protected $model = Game::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->words(3, true);

        return [
            'publisher_id' => Publisher::factory(),
            'name' => Str::title($name),
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(8)),
            'is_active' => true,
        ];
    }

    public function withImage(?string $url = null): static
    {
        return $this->afterCreating(function (Game $game) use ($url): void {
            app(GameImageService::class)->setPrimaryUrl(
                $game,
                $url ?? fake()->imageUrl(640, 960, 'sports'),
            );
        });
    }
}
