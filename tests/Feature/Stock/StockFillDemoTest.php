<?php

use App\Models\Medicine;
use App\Services\Stock\StockLedger;

it('gives every out-of-stock medicine an opening batch through the ledger', function () {
    $medicines = Medicine::factory()->count(3)->create(['latest_mrp' => 0, 'is_active' => true]);

    $this->artisan('stock:fill-demo')->assertSuccessful();

    foreach ($medicines as $medicine) {
        $batch = $medicine->batches()->first();
        expect($batch)->not->toBeNull()
            ->and($batch->qty_on_hand)->toBeGreaterThan(0)
            ->and((float) $batch->mrp)->toBeGreaterThan(0)
            ->and($batch->expiry_date->isFuture())->toBeTrue();
    }

    expect(app(StockLedger::class)->mismatches())->toBe([]);
});
