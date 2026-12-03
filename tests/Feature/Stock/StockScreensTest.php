<?php

use App\Enums\MovementType;
use App\Models\Medicine;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Stock\AdjustmentService;
use App\Services\Stock\ReorderService;
use App\Services\Stock\StockLedger;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->owner()->create();
    $this->salesman = User::factory()->salesman()->create();
    $this->medicine = Medicine::factory()->create(['units_per_strip' => 10, 'strips_per_box' => 10, 'rack_location' => 'A1', 'reorder_level' => 50]);
});

it('writes damage adjustments through the ledger', function () {
    $batch = stockIn($this->medicine, 100);

    $this->actingAs($this->owner)->post('/adjustments', [
        'type' => 'damage', 'reason' => 'Water damage',
        'items' => [['batch_id' => $batch->id, 'quantity' => 7]],
    ])->assertRedirect();

    expect($batch->fresh()->qty_on_hand)->toBe(93);
    $m = StockMovement::query()->where('type', MovementType::AdjustmentDamage)->sole();
    expect($m->quantity)->toBe(-7)->and($m->reference_type)->toBe(StockAdjustment::class);
    expect(StockAdjustment::query()->sole()->adjustment_no)->toStartWith('ADJ-');
    expect(app(StockLedger::class)->mismatches())->toBe([]);
});

it('requires a reason and blocks more than on hand', function () {
    $batch = stockIn($this->medicine, 5);

    $this->actingAs($this->owner)->post('/adjustments', ['type' => 'lost', 'reason' => '', 'items' => [['batch_id' => $batch->id, 'quantity' => 1]]])
        ->assertSessionHasErrors('reason');
    $this->actingAs($this->owner)->post('/adjustments', ['type' => 'lost', 'reason' => 'gone', 'items' => [['batch_id' => $batch->id, 'quantity' => 6]]])
        ->assertSessionHasErrors('general');

    expect($batch->fresh()->qty_on_hand)->toBe(5);
});

it('only writes off expired batches', function () {
    $fresh = stockIn($this->medicine, 10, now()->addYear()->endOfMonth()->toDateString(), 'F');
    $old = stockIn($this->medicine, 10, now()->subMonth()->endOfMonth()->toDateString(), 'X');
    $svc = app(AdjustmentService::class);

    expect(fn () => $svc->create('expired_writeoff', 'exp', [['batch_id' => $fresh->id, 'quantity_change' => 10]], $this->owner))
        ->toThrow(InvalidArgumentException::class);

    $svc->create('expired_writeoff', 'exp', [['batch_id' => $old->id, 'quantity_change' => 10]], $this->owner);
    expect($old->fresh()->qty_on_hand)->toBe(0)
        ->and(StockMovement::query()->where('type', MovementType::ExpiredWriteoff)->sum('quantity'))->toBe(-10);
});

it('posts a stock count as count corrections in both directions', function () {
    $a = stockIn($this->medicine, 20, batchNo: 'A');
    $b = stockIn($this->medicine, 20, now()->addYears(2)->endOfMonth()->toDateString(), 'B');

    $this->actingAs($this->owner)->post('/stock-counts', [
        'scope' => 'Rack A1',
        'items' => [['batch_id' => $a->id, 'counted_qty' => 18], ['batch_id' => $b->id, 'counted_qty' => 23]],
    ])->assertRedirect();

    expect($a->fresh()->qty_on_hand)->toBe(18)->and($b->fresh()->qty_on_hand)->toBe(23);
    $adj = StockAdjustment::query()->sole();
    expect($adj->type)->toBe('count')->and($adj->scope)->toBe('Rack A1')->and($adj->items()->count())->toBe(2);
    expect(app(StockLedger::class)->mismatches())->toBe([]);
});

it('shows the count sheet for a rack', function () {
    stockIn($this->medicine, 20);

    $this->actingAs($this->owner)->get('/stock-counts?rack=A1')
        ->assertInertia(fn (Assert $p) => $p->component('stock/count')->has('batches', 1));
});

it('keeps purchase price and cost value away from salesman on stock pages', function () {
    stockIn($this->medicine, 20, cost: 1.75);

    $this->actingAs($this->salesman)->get('/stock')->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('stock/index')
            ->where('totals.cost_value', null)
            ->where('rows.data.0.cost_value', null));
    $this->actingAs($this->salesman)->get('/stock?view=batch')
        ->assertInertia(fn (Assert $p) => $p->where('rows.data.0.purchase_price', null));
    $this->actingAs($this->salesman)->get('/expiry')->assertOk();

    $this->actingAs($this->owner)->get('/stock?view=batch')
        ->assertInertia(fn (Assert $p) => $p->where('rows.data.0.purchase_price', '1.75'));
});

it('blocks salesman from adjustments, counts and reorder', function () {
    foreach (['/adjustments', '/adjustments/create', '/stock-counts', '/reorder', '/reorder/csv'] as $url) {
        $this->actingAs($this->salesman)->get($url)->assertForbidden();
    }
});

it('groups expiry buckets', function () {
    stockIn($this->medicine, 5, now()->subMonth()->endOfMonth()->toDateString(), 'EXP');
    stockIn($this->medicine, 5, now()->addDays(20)->toDateString(), 'SOON');
    stockIn($this->medicine, 5, now()->addYears(2)->endOfMonth()->toDateString(), 'LONG');

    $this->actingAs($this->owner)->get('/expiry')
        ->assertInertia(fn (Assert $p) => $p->component('stock/expiry')
            ->has('rows', 2)->where('counts.expired', 1)->where('counts.30', 1));
});

it('builds a reorder list with suggested quantity', function () {
    stockIn($this->medicine, 30);
    $other = Medicine::factory()->create(['reorder_level' => 5]);
    stockIn($other, 100);

    $groups = app(ReorderService::class)->list();
    expect($groups)->toHaveCount(1);
    $item = $groups[0]['items'][0];
    expect($item['medicine_id'])->toBe($this->medicine->id)
        ->and($item['suggested_packs'])->toBeGreaterThanOrEqual(1);

    $this->actingAs($this->owner)->get('/reorder')->assertOk();
    $this->actingAs($this->owner)->get('/reorder/csv')->assertOk();
});
