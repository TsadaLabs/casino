<?php

namespace App\Services;

use App\Models\User;
use Faker\Factory as FakerFactory;
use Faker\Generator;
use RuntimeException;

class PlayerUsernameGenerator
{
    private const MAX_ATTEMPTS = 20;

    private const ADJECTIVES = [
        'Brave',
        'Bright',
        'Clever',
        'Cosmic',
        'Golden',
        'Happy',
        'Lucky',
        'Magic',
        'Neon',
        'Rapid',
        'Royal',
        'Silver',
        'Smart',
        'Sunny',
        'Swift',
    ];

    private const NOUNS = [
        'Ace',
        'Champion',
        'Hero',
        'Player',
        'Rocket',
        'Spinner',
        'Star',
        'Winner',
    ];

    private Generator $faker;

    public function __construct()
    {
        $this->faker = FakerFactory::create('en_US');
    }

    public function generate(): string
    {
        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            $candidate = $this->candidate();

            if (! User::query()->where('username', $candidate)->exists()) {
                return $candidate;
            }
        }

        throw new RuntimeException('Unable to generate a unique player username.');
    }

    private function candidate(): string
    {
        return sprintf(
            '%s%s%d',
            $this->faker->randomElement(self::ADJECTIVES),
            $this->faker->randomElement(self::NOUNS),
            $this->faker->numberBetween(1000, 999999),
        );
    }
}
