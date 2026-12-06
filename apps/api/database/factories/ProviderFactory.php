<?php

namespace Database\Factories;

use App\Models\Provider;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Provider>
 */
class ProviderFactory extends Factory
{
    protected $model = Provider::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->company();

        return [
            'name' => $name,
            'display_name' => $name,
            'deposit_description' => null,
            'withdrawal_description' => null,
            'display_icon' => null,
            'sort_order' => 0,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(8)),
            'type' => $this->faker->randomElement(Provider::types()),
            'is_active' => $this->faker->boolean(90),
            'config' => null,
        ];
    }
}
