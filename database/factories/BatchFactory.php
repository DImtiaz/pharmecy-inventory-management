<?php

namespace Database\Factories;

use App\Models\Batch;
use App\Models\Medicine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Batch>
 */
class BatchFactory extends Factory
{
    public function definition(): array
    {
        return [
            'medicine_id' => Medicine::factory(),
            'batch_no' => strtoupper(fake()->unique()->bothify('B##??##')),
            'mfg_date' => now()->subMonths(6)->startOfMonth()->toDateString(),
            'expiry_date' => now()->addMonths(18)->endOfMonth()->toDateString(),
            'purchase_price' => 2.00,
            'mrp' => 2.50,
        ];
    }

    public function expiringInDays(int $days): static
    {
        return $this->state(fn () => ['expiry_date' => now()->addDays($days)->toDateString()]);
    }

    public function expired(): static
    {
        return $this->state(fn () => ['expiry_date' => now()->subMonth()->endOfMonth()->toDateString()]);
    }
}
