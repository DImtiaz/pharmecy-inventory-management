<?php

use App\Enums\MovementType;
use App\Exceptions\StockException;
use App\Models\Batch;
use App\Models\Medicine;
use App\Models\StockMovement;
use App\Services\Stock\StockLedger;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->ledger = app(StockLedger::class);
    $this->medicine = Medicine::factory()->create();
});

it('writes a movement and updates the cached quantity together', function () {
    $batch = stockIn($this->medicine, 100);

    $this->ledger->move($batch, MovementType::Sale, -30);

    expect($batch->fresh()->qty_on_hand)->toBe(70)
        ->and(StockMovement::query()->count())->toBe(2)
        ->and(StockMovement::query()->latest('id')->first())
        ->type->toBe(MovementType::Sale)
        ->quantity->toBe(-30)
        ->balance_after->toBe(70);
});

it('keeps qty_on_hand equal to the ledger sum after many movements', function () {
    $batch = stockIn($this->medicine, 50);
    $this->ledger->move($batch, MovementType::Sale, -20);
    $this->ledger->move($batch, MovementType::CustomerReturn, 5);
    $this->ledger->move($batch, MovementType::AdjustmentCount, -3);
    $this->ledger->move($batch, MovementType::AdjustmentDamage, -2);

    expect($batch->fresh()->qty_on_hand)->toBe(30)
        ->and($this->ledger->ledgerQuantity($batch->id))->toBe(30)
        ->and($this->ledger->mismatches())->toBe([]);
});

it('refuses to go below zero and writes nothing', function () {
    $batch = stockIn($this->medicine, 5);

    expect(fn () => $this->ledger->move($batch, MovementType::Sale, -6))
        ->toThrow(StockException::class);

    expect($batch->fresh()->qty_on_hand)->toBe(5)
        ->and(StockMovement::query()->count())->toBe(1);
});

it('rejects quantities with the wrong sign for the type', function () {
    $batch = stockIn($this->medicine, 5);

    expect(fn () => $this->ledger->move($batch, MovementType::Sale, 2))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $this->ledger->move($batch, MovementType::Purchase, -2))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $this->ledger->move($batch, MovementType::Sale, 0))->toThrow(InvalidArgumentException::class);
});

it('never sells from an expired batch, even when asked directly', function () {
    $batch = stockIn($this->medicine, 10, now()->subMonth()->endOfMonth()->toDateString());

    expect(fn () => $this->ledger->move($batch, MovementType::Sale, -1))->toThrow(StockException::class);
    // Writing it off is allowed.
    $this->ledger->move($batch, MovementType::ExpiredWriteoff, -10);

    expect($batch->fresh()->qty_on_hand)->toBe(0);
});

it('adds to the same batch for the same medicine, batch no and expiry', function () {
    $expiry = now()->addYear()->endOfMonth()->toDateString();
    $a = stockIn($this->medicine, 10, $expiry, 'X1', cost: 2.0);
    $b = stockIn($this->medicine, 30, $expiry, 'X1', cost: 3.0);
    $c = stockIn($this->medicine, 5, now()->addYears(2)->endOfMonth()->toDateString(), 'X1');

    expect($a->id)->toBe($b->id)
        ->and($c->id)->not->toBe($a->id)
        ->and($b->qty_on_hand)->toBe(40)
        ->and((float) $b->purchase_price)->toBe(2.75) // weighted average
        ->and(Batch::query()->count())->toBe(2);
});

it('updates the medicine latest MRP on stock in', function () {
    stockIn($this->medicine, 10, mrp: 3.75);

    expect((float) $this->medicine->fresh()->latest_mrp)->toBe(3.75);
});

it('rolls back the movement when the surrounding transaction fails', function () {
    $batch = stockIn($this->medicine, 10);

    try {
        DB::transaction(function () use ($batch) {
            $this->ledger->move($batch, MovementType::Sale, -4);
            throw new RuntimeException('boom');
        });
    } catch (RuntimeException) {
    }

    expect($batch->fresh()->qty_on_hand)->toBe(10)
        ->and(StockMovement::query()->count())->toBe(1);
});

it('stock:verify passes on a clean ledger and reports a mismatch', function () {
    $batch = stockIn($this->medicine, 10);

    $this->artisan('stock:verify')->assertSuccessful()->expectsOutputToContain('Stock OK');

    // Simulate corruption done outside the ledger.
    DB::table('batches')->where('id', $batch->id)->update(['qty_on_hand' => 99]);

    $this->artisan('stock:verify')->assertFailed()->expectsOutputToContain('do not match');
});
