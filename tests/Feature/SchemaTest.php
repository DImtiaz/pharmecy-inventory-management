<?php

use App\Models\Batch;
use App\Models\Medicine;
use App\Models\Shop;

it('fills shop_id automatically and wires relations', function () {
    $batch = Batch::factory()->create();

    expect($batch->shop_id)->toBe(Shop::current()->id)
        ->and($batch->medicine)->toBeInstanceOf(Medicine::class)
        ->and($batch->medicine->batches)->toHaveCount(1);
});

it('guards qty_on_hand against mass assignment', function () {
    $batch = Batch::factory()->create();
    $batch->fill(['qty_on_hand' => 999])->save();

    expect($batch->fresh()->qty_on_hand)->toBe(0);
});

it('hides batch purchase price unless made visible', function () {
    $batch = Batch::factory()->create();

    expect($batch->toArray())->not->toHaveKey('purchase_price')
        ->and($batch->makeVisible('purchase_price')->toArray())->toHaveKey('purchase_price');
});

it('searches medicines by brand, generic and barcode', function () {
    $m = Medicine::factory()->create(['brand_name' => 'Napa', 'generic_name' => 'Paracetamol']);
    $m->barcodes()->create(['barcode' => '8901234567890']);
    Medicine::factory()->create(['brand_name' => 'Seclo', 'generic_name' => 'Omeprazole']);

    expect(Medicine::search('nap')->pluck('id')->all())->toBe([$m->id])
        ->and(Medicine::search('parac')->pluck('id')->all())->toBe([$m->id])
        ->and(Medicine::search('8901234567890')->pluck('id')->all())->toBe([$m->id]);
});
