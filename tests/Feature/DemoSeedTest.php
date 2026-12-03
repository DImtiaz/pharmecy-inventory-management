<?php

use App\Models\Medicine;
use App\Models\Sale;
use App\Models\User;
use App\Services\Stock\StockLedger;
use Database\Seeders\DemoSeeder;

it('seeds consistent demo data', function () {
    $this->seed(DemoSeeder::class);

    expect(Medicine::query()->count())->toBeGreaterThan(250)
        ->and(Sale::query()->count())->toBeGreaterThan(1000)
        ->and(User::query()->where('email', 'owner@demo.test')->sole()->isOwner())->toBeTrue()
        ->and(User::query()->where('email', 'salesman@demo.test')->sole()->isOwner())->toBeFalse()
        ->and(app(StockLedger::class)->mismatches())->toBe([]);

    $this->artisan('stock:verify')->assertSuccessful();
});
