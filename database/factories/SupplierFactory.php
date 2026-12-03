<?php

namespace Database\Factories;

use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'company' => fake()->company(),
            'phone' => '01'.fake()->randomElement(['3', '5', '6', '7', '8', '9']).fake()->numerify('########'),
            'address' => fake()->city(),
            'opening_due' => 0,
        ];
    }
}
