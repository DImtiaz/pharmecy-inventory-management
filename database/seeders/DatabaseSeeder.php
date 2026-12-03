<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Demo mode (or local development) gets the full GreenLife Pharmacy demo data.
     * A real install gets only the shop and one owner account.
     */
    public function run(): void
    {
        if (config('pharmacy.demo_mode') || app()->environment('local', 'testing')) {
            $this->call(DemoSeeder::class);

            return;
        }

        $this->call(InitialSeeder::class);
    }
}
