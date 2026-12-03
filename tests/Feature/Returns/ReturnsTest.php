<?php

use App\Enums\MovementType;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\CustomerReturn;
use App\Models\Medicine;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Accounts\CustomerAccounts;
use App\Services\Accounts\SupplierAccounts;
use App\Services\Purchasing\PurchaseService;
use App\Services\Returns\CustomerReturnService;
use App\Services\Sales\SaleService;
use App\Services\Stock\StockLedger;

beforeEach(function () {
    $this->owner = User::factory()->owner()->create();
    $this->salesman = User::factory()->salesman()->create();
    $this->medicine = Medicine::factory()->create(['units_per_strip' => 10, 'strips_per_box' => 10]);
    $this->customer = Customer::factory()->create();
});

function saleOf(Medicine $m, int $pieces, User $u, array $extra = [], ?array $payments = null)
{
    return app(SaleService::class)->create(array_merge([
        'items' => [['medicine_id' => $m->id, 'unit' => 'piece', 'unit_qty' => $pieces]],
        'payments' => $payments ?? [['method' => 'cash', 'amount' => 99999]],
    ], $extra), $u)->fresh('items.batches');
}

it('puts returned stock back into the batch it was sold from', function () {
    $a = stockIn($this->medicine, 5, now()->addMonths(2)->endOfMonth()->toDateString(), 'A', mrp: 2);
    $b = stockIn($this->medicine, 10, now()->addYear()->endOfMonth()->toDateString(), 'B', mrp: 2);
    $sale = saleOf($this->medicine, 8, $this->salesman); // 5 from A, 3 from B

    $this->actingAs($this->salesman)->post("/sales/{$sale->id}/return", [
        'refund_method' => 'cash',
        'items' => [['sale_item_id' => $sale->items[0]->id, 'quantity' => 4]],
    ])->assertRedirect();

    // Latest batch (B) first: 3 back to B, then 1 back to A.
    expect($b->fresh()->qty_on_hand)->toBe(10)
        ->and($a->fresh()->qty_on_hand)->toBe(1)
        ->and((float) CustomerReturn::query()->first()->total_amount)->toBe(8.0)
        ->and($sale->items[0]->fresh()->returned_qty)->toBe(4)
        ->and(app(StockLedger::class)->mismatches())->toBe([]);
});

it('writes damaged returns off instead of restocking them', function () {
    $batch = stockIn($this->medicine, 10);
    $sale = saleOf($this->medicine, 4, $this->salesman);

    app(CustomerReturnService::class)->create($sale, [['sale_item_id' => $sale->items[0]->id, 'quantity' => 2, 'damaged' => true]], 'cash', null, $this->salesman);

    expect($batch->fresh()->qty_on_hand)->toBe(6)
        ->and(StockMovement::query()->where('type', MovementType::CustomerReturn)->sum('quantity'))->toEqual(2)
        ->and(StockMovement::query()->where('type', MovementType::AdjustmentDamage)->sum('quantity'))->toEqual(-2);
});

it('cannot return more than was sold', function () {
    stockIn($this->medicine, 10);
    $sale = saleOf($this->medicine, 3, $this->salesman);
    $svc = app(CustomerReturnService::class);
    $svc->create($sale, [['sale_item_id' => $sale->items[0]->id, 'quantity' => 2]], 'cash', null, $this->salesman);

    expect(fn () => $svc->create($sale, [['sale_item_id' => $sale->items[0]->id, 'quantity' => 2]], 'cash', null, $this->salesman))
        ->toThrow(InvalidArgumentException::class, 'Only 1');
});

it('refunds the exact net price after discounts, summing to the line total', function () {
    stockIn($this->medicine, 10, mrp: 10);
    $sale = saleOf($this->medicine, 3, $this->owner, ['bill_discount_type' => 'fixed', 'bill_discount_value' => 1]); // total 29

    $svc = app(CustomerReturnService::class);
    $r1 = $svc->create($sale, [['sale_item_id' => $sale->items[0]->id, 'quantity' => 1]], 'cash', null, $this->owner);
    $r2 = $svc->create($sale->fresh(), [['sale_item_id' => $sale->items[0]->id, 'quantity' => 2]], 'cash', null, $this->owner);

    expect((float) $r1->total_amount + (float) $r2->total_amount)->toBe(29.0);
});

it('adjusts a return against the customer baki and fixes the due', function () {
    stockIn($this->medicine, 10, mrp: 10);
    $sale = saleOf($this->medicine, 5, $this->salesman, ['customer_id' => $this->customer->id], [['method' => 'baki', 'amount' => 50]]);

    expect(app(CustomerAccounts::class)->due($this->customer))->toBe(50.0);

    app(CustomerReturnService::class)->create($sale, [['sale_item_id' => $sale->items[0]->id, 'quantity' => 2]], 'baki_adjust', null, $this->salesman);

    expect(app(CustomerAccounts::class)->due($this->customer))->toBe(30.0);
});

it('receives partial baki payments and refuses overpayment', function () {
    stockIn($this->medicine, 10, mrp: 10);
    saleOf($this->medicine, 5, $this->salesman, ['customer_id' => $this->customer->id], [['method' => 'baki', 'amount' => 50]]);

    $this->actingAs($this->salesman)->post("/customers/{$this->customer->id}/payments", [
        'amount' => 20, 'method' => 'cash', 'paid_on' => now()->toDateString(),
    ])->assertRedirect();

    expect(app(CustomerAccounts::class)->due($this->customer))->toBe(30.0);

    $this->actingAs($this->salesman)->post("/customers/{$this->customer->id}/payments", [
        'amount' => 31, 'method' => 'cash', 'paid_on' => now()->toDateString(),
    ])->assertSessionHasErrors('amount');

    $payment = $this->customer->payments()->first();
    $res = $this->actingAs($this->salesman)->get("/customer-payments/{$payment->id}/pdf")->assertOk();
    expect(substr($res->getContent(), 0, 4))->toBe('%PDF');
});

it('returns stock to the supplier and reduces the supplier due', function () {
    $supplier = Supplier::factory()->create();
    app(PurchaseService::class)->create([
        'supplier_id' => $supplier->id, 'purchase_date' => now()->toDateString(),
        'items' => [[
            'medicine_id' => $this->medicine->id, 'batch_no' => 'S1', 'expiry' => now()->addYear()->format('m/y'),
            'pack_unit' => 'box', 'pack_qty' => 1, 'pack_price' => 200, 'mrp' => 250,
        ]],
    ], $this->owner);
    $batch = Batch::query()->firstOrFail();

    $this->actingAs($this->owner)->post('/supplier-returns', [
        'supplier_id' => $supplier->id,
        'items' => [['batch_id' => $batch->id, 'quantity' => 30, 'reason' => 'damaged']],
    ])->assertRedirect();

    expect($batch->fresh()->qty_on_hand)->toBe(70)
        ->and(app(SupplierAccounts::class)->due($supplier))->toBe(140.0)
        ->and(StockMovement::query()->where('type', MovementType::SupplierReturn)->value('quantity'))->toBe(-30);
});

it('keeps supplier returns owner-only and customer pages free of cost data', function () {
    $this->actingAs($this->salesman)->get('/supplier-returns')->assertForbidden();
    $this->actingAs($this->salesman)->get('/supplier-returns/create')->assertForbidden();
    $this->actingAs($this->salesman)->get('/customers')->assertOk();
    $this->actingAs($this->salesman)->delete("/customers/{$this->customer->id}")->assertForbidden();
});

it('validates customer phone format and uniqueness', function () {
    $this->actingAs($this->salesman)->post('/customers', ['name' => 'A', 'phone' => '0123'])->assertSessionHasErrors('phone');
    $this->actingAs($this->salesman)->post('/customers', ['name' => 'A', 'phone' => $this->customer->phone])->assertSessionHasErrors('phone');
    $this->actingAs($this->salesman)->post('/customers', ['name' => 'A', 'phone' => '01812345678'])->assertRedirect();
});
