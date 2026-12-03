<?php

use App\Enums\MovementType;
use App\Exceptions\StockException;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\HeldBill;
use App\Models\Medicine;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Accounts\CustomerAccounts;
use App\Services\Sales\SaleService;
use App\Services\SettingsService;
use App\Services\Stock\StockLedger;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->owner()->create();
    $this->salesman = User::factory()->salesman()->create();
    $this->medicine = Medicine::factory()->create(['units_per_strip' => 10, 'strips_per_box' => 10]);
    $this->sales = app(SaleService::class);
});

function sell(User $user, array $items, array $payments = [], array $extra = []): Sale
{
    $sale = app(SaleService::class)->create(array_merge(['items' => $items, 'payments' => $payments ?: [['method' => 'cash', 'amount' => 999999]]], $extra), $user);

    return $sale->fresh(['items.batches', 'payments']);
}

it('sells a strip as 10 pieces at batch MRP and writes a sale movement', function () {
    $batch = stockIn($this->medicine, 100, mrp: 2.5);

    $sale = sell($this->salesman, [['medicine_id' => $this->medicine->id, 'unit' => 'strip', 'unit_qty' => 2]], [['method' => 'cash', 'amount' => 100]]);

    expect($sale->invoice_no)->toMatch('/^INV-\d{4}-000001$/')
        ->and((float) $sale->total)->toBe(50.0)
        ->and((float) $sale->change_amount)->toBe(50.0)
        ->and($sale->items[0]->quantity)->toBe(20)
        ->and($batch->fresh()->qty_on_hand)->toBe(80)
        ->and(StockMovement::query()->where('type', MovementType::Sale)->sum('quantity'))->toEqual(-20)
        ->and(app(StockLedger::class)->mismatches())->toBe([]);
});

it('sells loose pieces', function () {
    $batch = stockIn($this->medicine, 15);

    sell($this->salesman, [['medicine_id' => $this->medicine->id, 'unit' => 'piece', 'unit_qty' => 3]]);

    expect($batch->fresh()->qty_on_hand)->toBe(12);
});

it('uses FEFO and splits one line across two batches with their own MRPs', function () {
    $soon = stockIn($this->medicine, 5, now()->addMonths(2)->endOfMonth()->toDateString(), 'SOON', mrp: 2.0);
    $late = stockIn($this->medicine, 50, now()->addYear()->endOfMonth()->toDateString(), 'LATE', mrp: 3.0);

    $sale = sell($this->salesman, [['medicine_id' => $this->medicine->id, 'unit' => 'piece', 'unit_qty' => 8]]);

    expect($soon->fresh()->qty_on_hand)->toBe(0)
        ->and($late->fresh()->qty_on_hand)->toBe(47)
        ->and($sale->items[0]->batches)->toHaveCount(2)
        ->and((float) $sale->total)->toBe(19.0); // 5×2 + 3×3
});

it('never sells an expired batch', function () {
    stockIn($this->medicine, 100, now()->subMonth()->endOfMonth()->toDateString(), 'OLD');

    expect(fn () => sell($this->salesman, [['medicine_id' => $this->medicine->id, 'unit' => 'piece', 'unit_qty' => 1]]))
        ->toThrow(StockException::class);

    expect(Sale::query()->count())->toBe(0);
});

it('handles two lines of the same medicine against the same batches', function () {
    stockIn($this->medicine, 6, now()->addMonths(2)->endOfMonth()->toDateString(), 'A');
    stockIn($this->medicine, 6, now()->addYear()->endOfMonth()->toDateString(), 'B');

    sell($this->salesman, [
        ['medicine_id' => $this->medicine->id, 'unit' => 'piece', 'unit_qty' => 5],
        ['medicine_id' => $this->medicine->id, 'unit' => 'piece', 'unit_qty' => 5],
    ]);

    expect(Batch::query()->sum('qty_on_hand'))->toEqual(2);
});

it('caps discount for a salesman but not for the owner', function () {
    stockIn($this->medicine, 100, mrp: 10);
    app(SettingsService::class)->set(['max_discount_percent' => 5]);

    expect(fn () => sell($this->salesman, [['medicine_id' => $this->medicine->id, 'unit' => 'piece', 'unit_qty' => 10, 'discount_type' => 'percent', 'discount_value' => 10]]))
        ->toThrow(InvalidArgumentException::class, 'above the allowed 5%');

    expect(fn () => sell($this->salesman, [['medicine_id' => $this->medicine->id, 'unit' => 'piece', 'unit_qty' => 10]], [], ['bill_discount_type' => 'fixed', 'bill_discount_value' => 6]))
        ->toThrow(InvalidArgumentException::class, 'Total discount');

    $ok = sell($this->salesman, [['medicine_id' => $this->medicine->id, 'unit' => 'piece', 'unit_qty' => 10, 'discount_type' => 'percent', 'discount_value' => 5]]);
    $owner = sell($this->owner, [['medicine_id' => $this->medicine->id, 'unit' => 'piece', 'unit_qty' => 10]], [], ['bill_discount_type' => 'percent', 'bill_discount_value' => 20]);

    expect((float) $ok->total)->toBe(95.0)->and((float) $owner->total)->toBe(80.0);
});

it('spreads a bill discount over the lines exactly', function () {
    $other = Medicine::factory()->create();
    stockIn($this->medicine, 100, mrp: 10);
    stockIn($other, 100, mrp: 7);

    $sale = sell($this->owner, [
        ['medicine_id' => $this->medicine->id, 'unit' => 'piece', 'unit_qty' => 1],
        ['medicine_id' => $other->id, 'unit' => 'piece', 'unit_qty' => 1],
    ], [], ['bill_discount_type' => 'fixed', 'bill_discount_value' => 1]);

    expect((float) $sale->total)->toBe(16.0)
        ->and(round($sale->items->sum(fn ($i) => (float) $i->line_total), 2))->toBe(16.0);
});

it('accepts split payments and baki for a named customer', function () {
    stockIn($this->medicine, 100, mrp: 10);
    $customer = Customer::factory()->create();

    $sale = sell($this->salesman, [['medicine_id' => $this->medicine->id, 'unit' => 'piece', 'unit_qty' => 10]], [
        ['method' => 'bkash', 'amount' => 30],
        ['method' => 'cash', 'amount' => 50],
        ['method' => 'baki', 'amount' => 20],
    ], ['customer_id' => $customer->id]);

    expect((float) $sale->paid_amount)->toBe(80.0)
        ->and((float) $sale->due_amount)->toBe(20.0)
        ->and($sale->payments->pluck('amount', 'method')->map(fn ($a) => (float) $a)->all())->toBe(['bkash' => 30.0, 'cash' => 50.0, 'baki' => 20.0])
        ->and(app(CustomerAccounts::class)->due($customer))->toBe(20.0);
});

it('requires a customer for baki and full payment otherwise', function () {
    stockIn($this->medicine, 100, mrp: 10);
    $item = [['medicine_id' => $this->medicine->id, 'unit' => 'piece', 'unit_qty' => 10]];

    expect(fn () => sell($this->salesman, $item, [['method' => 'baki', 'amount' => 100]]))->toThrow(InvalidArgumentException::class, 'customer')
        ->and(fn () => sell($this->salesman, $item, [['method' => 'cash', 'amount' => 50]]))->toThrow(InvalidArgumentException::class, 'short')
        ->and(fn () => sell($this->salesman, $item, [['method' => 'card', 'amount' => 150]]))->toThrow(InvalidArgumentException::class, 'Only cash');
});

it('records cost from each batch purchase price for profit', function () {
    stockIn($this->medicine, 5, now()->addMonths(2)->endOfMonth()->toDateString(), 'A', cost: 1.0, mrp: 2.0);
    stockIn($this->medicine, 5, now()->addYear()->endOfMonth()->toDateString(), 'B', cost: 1.5, mrp: 2.0);

    $sale = sell($this->owner, [['medicine_id' => $this->medicine->id, 'unit' => 'piece', 'unit_qty' => 8]]);

    expect((float) $sale->cost_total)->toBe(9.5) // 5×1.0 + 3×1.5
        ->and((float) $sale->total - (float) $sale->cost_total)->toBe(6.5);
});

it('posts a sale through the POS endpoint and redirects with the last sale', function () {
    stockIn($this->medicine, 100, mrp: 2.5);

    $this->actingAs($this->salesman)->post('/pos/sales', [
        'items' => [['medicine_id' => $this->medicine->id, 'unit' => 'strip', 'unit_qty' => 1]],
        'payments' => [['method' => 'cash', 'amount' => 30]],
    ])->assertRedirect('/pos')->assertSessionHas('last_sale.change', '5.00');
});

it('shows a POS error instead of crashing on not enough stock', function () {
    stockIn($this->medicine, 3);

    $this->actingAs($this->salesman)->post('/pos/sales', [
        'items' => [['medicine_id' => $this->medicine->id, 'unit' => 'strip', 'unit_qty' => 1]],
        'payments' => [['method' => 'cash', 'amount' => 30]],
    ])->assertSessionHasErrors('general');
});

it('never sends cost or profit to a salesman on the sale page', function () {
    stockIn($this->medicine, 100, cost: 1.5, mrp: 2.5);
    $sale = sell($this->salesman, [['medicine_id' => $this->medicine->id, 'unit' => 'piece', 'unit_qty' => 2]]);

    $this->actingAs($this->salesman)->get("/sales/{$sale->id}")
        ->assertInertia(fn (Assert $p) => $p->where('sale.profit', null)->missing('sale.cost_total'));

    $this->actingAs($this->owner)->get("/sales/{$sale->id}")
        ->assertInertia(fn (Assert $p) => $p->where('sale.profit', '2.00'));

    $this->actingAs($this->salesman)->getJson("/pos/batches/{$this->medicine->id}")
        ->assertOk()->assertJsonMissingPath('batches.0.purchase_price');
});

it('voids a sale (owner only) and puts stock back in the same batch', function () {
    $batch = stockIn($this->medicine, 10);
    $sale = sell($this->salesman, [['medicine_id' => $this->medicine->id, 'unit' => 'piece', 'unit_qty' => 4]]);

    $this->actingAs($this->salesman)->post("/sales/{$sale->id}/void", ['reason' => 'mistake'])->assertForbidden();
    $this->actingAs($this->owner)->post("/sales/{$sale->id}/void", ['reason' => 'mistake'])->assertRedirect();

    expect($sale->fresh()->status)->toBe('voided')
        ->and($batch->fresh()->qty_on_hand)->toBe(10)
        ->and(StockMovement::query()->where('type', MovementType::SaleVoid)->value('quantity'))->toBe(4);
});

it('holds and releases a bill', function () {
    $this->actingAs($this->salesman)->post('/pos/held', ['label' => 'Rahim', 'data' => ['lines' => [['x' => 1]]]])->assertRedirect('/pos');

    $held = HeldBill::query()->firstOrFail();
    $this->actingAs($this->salesman)->get('/pos')->assertInertia(fn (Assert $p) => $p->has('heldBills', 1));

    $this->actingAs($this->salesman)->delete("/pos/held/{$held->id}")->assertRedirect();
    expect(HeldBill::query()->count())->toBe(0);
});

it('renders the thermal receipt and the A5 PDF', function () {
    stockIn($this->medicine, 100);
    $sale = sell($this->salesman, [['medicine_id' => $this->medicine->id, 'unit' => 'piece', 'unit_qty' => 2]]);

    $this->actingAs($this->salesman)->get("/sales/{$sale->id}/receipt")
        ->assertOk()->assertSee($sale->invoice_no)->assertSee('Taka Five Only');

    $res = $this->actingAs($this->salesman)->get("/sales/{$sale->id}/pdf")->assertOk();
    expect($res->headers->get('Content-Type'))->toBe('application/pdf')
        ->and(substr($res->getContent(), 0, 4))->toBe('%PDF');
});

it('creates a customer from the POS with BD phone validation', function () {
    $this->actingAs($this->salesman)->postJson('/pos/customers', ['name' => 'Rahim', 'phone' => '0171234'])->assertUnprocessable();
    $this->actingAs($this->salesman)->postJson('/pos/customers', ['name' => 'Rahim', 'phone' => '01712345678'])->assertCreated();
    $this->actingAs($this->salesman)->getJson('/pos/customers?q=0171')->assertJsonPath('0.name', 'Rahim');
});
