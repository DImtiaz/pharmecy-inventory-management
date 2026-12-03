<?php

use App\Enums\MovementType;
use App\Models\Batch;
use App\Models\Medicine;
use App\Services\Stock\StockLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

// Concurrency tests manage their own file database (no RefreshDatabase).
pest()->extend(TestCase::class)->in('Concurrency');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Put stock in through the ledger (the only legal way) and return the batch.
 */
function stockIn(Medicine $medicine, int $pieces, ?string $expiry = null, string $batchNo = 'B1', float $cost = 2.0, float $mrp = 2.5): Batch
{
    return app(StockLedger::class)->receive($medicine, [
        'batch_no' => $batchNo,
        'expiry_date' => $expiry ?? now()->addYear()->endOfMonth()->toDateString(),
        'purchase_price' => $cost,
        'mrp' => $mrp,
    ], $pieces, MovementType::Opening);
}
