<?php

use App\Exceptions\StockException;
use App\Models\Medicine;
use App\Services\Stock\FefoAllocator;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->fefo = app(FefoAllocator::class);
    $this->medicine = Medicine::factory()->create();
});

function plan(array $allocation): array
{
    return array_map(fn ($a) => [$a['batch']->batch_no, $a['quantity']], $allocation);
}

it('picks the batch with the nearest valid expiry', function () {
    stockIn($this->medicine, 10, now()->addMonths(12)->endOfMonth()->toDateString(), 'LATE');
    stockIn($this->medicine, 10, now()->addMonths(3)->endOfMonth()->toDateString(), 'SOON');

    $result = DB::transaction(fn () => $this->fefo->allocate($this->medicine, 4));

    expect(plan($result))->toBe([['SOON', 4]]);
});

it('splits a line across two batches when the first runs short', function () {
    stockIn($this->medicine, 3, now()->addMonths(3)->endOfMonth()->toDateString(), 'SOON');
    stockIn($this->medicine, 10, now()->addMonths(12)->endOfMonth()->toDateString(), 'LATE');

    $result = DB::transaction(fn () => $this->fefo->allocate($this->medicine, 5));

    expect(plan($result))->toBe([['SOON', 3], ['LATE', 2]]);
});

it('skips expired batches entirely', function () {
    stockIn($this->medicine, 50, now()->subMonth()->endOfMonth()->toDateString(), 'OLD');
    stockIn($this->medicine, 5, now()->addMonths(6)->endOfMonth()->toDateString(), 'GOOD');

    $result = DB::transaction(fn () => $this->fefo->allocate($this->medicine, 5));

    expect(plan($result))->toBe([['GOOD', 5]])
        ->and(fn () => DB::transaction(fn () => $this->fefo->allocate($this->medicine, 6)))
        ->toThrow(StockException::class);
});

it('treats a batch expiring at the end of this month as still sellable today', function () {
    stockIn($this->medicine, 5, now()->endOfMonth()->toDateString(), 'EOM');

    expect(plan(DB::transaction(fn () => $this->fefo->allocate($this->medicine, 5))))->toBe([['EOM', 5]]);
});

it('honours a manual batch choice and refuses an expired one', function () {
    stockIn($this->medicine, 10, now()->addMonths(3)->endOfMonth()->toDateString(), 'SOON');
    $late = stockIn($this->medicine, 10, now()->addMonths(12)->endOfMonth()->toDateString(), 'LATE');
    $old = stockIn($this->medicine, 10, now()->subMonth()->endOfMonth()->toDateString(), 'OLD');

    expect(plan(DB::transaction(fn () => $this->fefo->allocate($this->medicine, 12, $late->id))))
        ->toBe([['LATE', 10], ['SOON', 2]])
        ->and(fn () => DB::transaction(fn () => $this->fefo->allocate($this->medicine, 1, $old->id)))
        ->toThrow(StockException::class, 'expired');
});
