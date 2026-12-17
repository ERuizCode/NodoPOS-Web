<?php

namespace Database\Factories;

use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Store>
 */
class StoreFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'T'.fake()->unique()->numerify('##'),
            'name' => fake()->company(),
            'address' => fake()->streetAddress(),
            'phone' => fake()->numerify('##########'),
            'tax_id' => fake()->optional()->bothify('???######???'),
            'locale' => 'es',
            'active' => true,
        ];
    }
}
