<?php

namespace Database\Factories;

use App\Models\Shop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shop>
 */
class ShopFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Test Pharmacy',
            'address' => 'Mirpur, Dhaka',
            'phone' => '01700000000',
            'licence_no' => 'DL-0000',
        ];
    }
}
