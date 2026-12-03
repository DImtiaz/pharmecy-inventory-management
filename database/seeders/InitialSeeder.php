<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * First-run data for a real shop: the shop row and one owner account.
 * Credentials come from OWNER_EMAIL / OWNER_PASSWORD, or a random password is printed.
 */
class InitialSeeder extends Seeder
{
    public function run(): void
    {
        $shop = Shop::current();
        $email = (string) env('OWNER_EMAIL', 'owner@shop.local');
        $password = (string) (env('OWNER_PASSWORD') ?: Str::password(14, symbols: false));

        if (User::query()->where('email', $email)->exists()) {
            return;
        }

        User::query()->create([
            'name' => 'Owner', 'email' => $email, 'password' => Hash::make($password),
            'shop_id' => $shop->id, 'role' => Role::Owner, 'locale' => 'en', 'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->command?->info("Owner account: {$email} / {$password}  (change it after first login)");
    }
}
