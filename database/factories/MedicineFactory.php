<?php

namespace Database\Factories;

use App\Enums\DosageForm;
use App\Models\Medicine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Medicine>
 */
class MedicineFactory extends Factory
{
    public function definition(): array
    {
        return [
            'brand_name' => ucfirst(fake()->unique()->lexify('????')).'x',
            'generic_name' => fake()->randomElement(['Paracetamol', 'Omeprazole', 'Amoxicillin', 'Cetirizine', 'Metformin']),
            'strength' => fake()->randomElement(['500 mg', '20 mg', '250 mg', '10 mg']),
            'dosage_form' => DosageForm::Tablet,
            'reorder_level' => 20,
            'units_per_strip' => 10,
            'strips_per_box' => 10,
            'latest_mrp' => 2.50,
            'prescription_required' => false,
            'controlled' => false,
            'is_active' => true,
        ];
    }

    /** A single-level item such as a syrup bottle. */
    public function bottle(): static
    {
        return $this->state(fn () => [
            'dosage_form' => DosageForm::Syrup,
            'units_per_strip' => null,
            'strips_per_box' => null,
            'latest_mrp' => 85,
        ]);
    }
}
