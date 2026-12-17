<?php

namespace Database\Factories;

use App\Models\Register;
use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Register>
 */
class RegisterFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'code' => 'C'.fake()->unique()->numerify('###'),
            'name' => fake()->words(2, true),
            'active' => true,
        ];
    }
}
