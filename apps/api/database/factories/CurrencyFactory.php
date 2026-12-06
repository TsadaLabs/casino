<?php

namespace Database\Factories;

use App\Models\Currency;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Currency>
 */
class CurrencyFactory extends Factory
{
    protected $model = Currency::class;

    public function definition(): array
    {
        return [
            'code' => Str::upper($this->faker->unique()->lexify('???')),
            'name' => $this->faker->unique()->word(),
            'symbol' => null,
            'precision' => 8,
            'is_default' => false,
            'is_enabled' => true,
            'sort_order' => $this->faker->numberBetween(1, 100),
        ];
    }
}
