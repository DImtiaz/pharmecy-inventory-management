<?php

use App\Enums\MovementType;
use App\Models\Batch;
use App\Models\Medicine;
use App\Models\Purchase;
use App\Models\PurchaseDraft;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Accounts\SupplierAccounts;
use App\Services\Purchasing\PurchaseService;
use App\Services\Purchasing\PurchaseWarnings;
use App\Services\Stock\StockLedger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->owner()->create();
    $this->supplier = Supplier::factory()->create();
    $this->medicine = Medicine::factory()->create(['units_per_strip' => 10, 'strips_per_box' => 10]);
});

function purchaseItem(Medicine $m, array $overrides = []): array
{
    return array_merge([
        'medicine_id' => $m->id,
        'batch_no' => 'B100',
        'expiry' => now()->addYears(2)->format('m/y'),
        'pack_unit' => 'box',
        'pack_qty' => 3,
        'bonus_qty' => 0,
        'pack_price' => 200,
        'mrp' => 250,
    ], $overrides);
}

function purchasePayload(Supplier $s, array $items, array $overrides = []): array
{
    return array_merge([
        'supplier_id' => $s->id,
        'supplier_invoice_no' => 'SUP-1',
        'purchase_date' => now()->toDateString(),
        'discount' => 0,
        'paid_amount' => 0,
        'items' => $items,
    ], $overrides);
}

it('converts packs to pieces and writes purchase movements', function () {
    $this->actingAs($this->owner)
        ->post('/purchases', purchasePayload($this->supplier, [purchaseItem($this->medicine)], ['paid_amount' => 100]))
        ->assertRedirect();

    $purchase = Purchase::query()->firstOrFail();
    $batch = Batch::query()->firstOrFail();

    expect($purchase->purchase_no)->toStartWith('PUR-')
        ->and((float) $purchase->total)->toBe(600.0)
        ->and($batch->qty_on_hand)->toBe(300)
        ->and((float) $batch->makeVisible('purchase_price')->purchase_price)->toBe(2.0)
        ->and((float) $batch->mrp)->toBe(2.5)
        ->and($batch->expiry_date->toDateString())->toBe(now()->addYears(2)->endOfMonth()->toDateString())
        ->and(StockMovement::query()->where('type', MovementType::Purchase)->sum('quantity'))->toEqual(300)
        ->and(app(SupplierAccounts::class)->due($this->supplier))->toBe(500.0)
        ->and(app(StockLedger::class)->mismatches())->toBe([]);
});

it('spreads cost over bonus pieces', function () {
    $this->actingAs($this->owner)->post('/purchases', purchasePayload($this->supplier, [
        purchaseItem($this->medicine, ['pack_unit' => 'strip', 'pack_qty' => 10, 'bonus_qty' => 25, 'pack_price' => 25]),
    ]))->assertRedirect();

    $batch = Batch::query()->firstOrFail()->makeVisible('purchase_price');

    expect($batch->qty_on_hand)->toBe(125)
        ->and((float) $batch->purchase_price)->toBe(2.0); // 250 / 125
});

it('rejects an expiry in the past', function () {
    $this->actingAs($this->owner)->post('/purchases', purchasePayload($this->supplier, [
        purchaseItem($this->medicine, ['expiry' => now()->subMonth()->format('m/y')]),
    ]))->assertSessionHasErrors('items.0.expiry');

    expect(Purchase::query()->count())->toBe(0)->and(Batch::query()->count())->toBe(0);
});

it('rejects a malformed expiry', function () {
    $this->actingAs($this->owner)->post('/purchases', purchasePayload($this->supplier, [
        purchaseItem($this->medicine, ['expiry' => '13/30']),
    ]))->assertSessionHasErrors('items.0.expiry');
});

it('accepts items as a JSON string (multipart form with photo) and stores the invoice photo', function () {
    Storage::fake('local');

    $this->actingAs($this->owner)->post('/purchases', purchasePayload($this->supplier, [], [
        'items' => json_encode([purchaseItem($this->medicine)]),
        'invoice_photo' => UploadedFile::fake()->image('invoice.jpg'),
    ]))->assertRedirect();

    $purchase = Purchase::query()->firstOrFail();
    Storage::disk('local')->assertExists($purchase->invoice_photo_path);

    $this->actingAs($this->owner)->get("/purchases/{$purchase->id}/photo")->assertOk();
});

it('raises a warning when purchase price is higher than MRP', function () {
    $w = app(PurchaseWarnings::class)->check([purchaseItem($this->medicine, ['pack_price' => 300, 'mrp' => 250])]);

    expect($w[0])->toContain('Purchase price is higher than MRP.');
});

it('raises a warning when MRP or price changed more than 15% since last purchase', function () {
    app(PurchaseService::class)->create(purchasePayload($this->supplier, [purchaseItem($this->medicine)]), $this->owner);

    $w = app(PurchaseWarnings::class)->check([
        purchaseItem($this->medicine, ['batch_no' => 'NEW', 'pack_price' => 240, 'mrp' => 300]),
    ]);

    expect(implode(' ', $w[0]))->toContain('MRP changed 20%')->toContain('Purchase price changed 20%');

    $none = app(PurchaseWarnings::class)->check([purchaseItem($this->medicine, ['batch_no' => 'NEW', 'pack_price' => 210, 'mrp' => 260])]);
    expect($none)->toBe([]);
});

it('warns about same batch with a different expiry, duplicates and short expiry', function () {
    app(PurchaseService::class)->create(purchasePayload($this->supplier, [purchaseItem($this->medicine)]), $this->owner);

    $w = app(PurchaseWarnings::class)->check([
        purchaseItem($this->medicine, ['expiry' => now()->addYears(3)->format('m/y')]),
        purchaseItem($this->medicine, ['batch_no' => 'DUP', 'expiry' => now()->addMonths(3)->format('m/y')]),
        purchaseItem($this->medicine, ['batch_no' => 'DUP', 'expiry' => now()->addMonths(3)->format('m/y')]),
    ]);

    expect(implode(' ', $w[0]))->toContain('already exists with a different expiry')
        ->and(implode(' ', $w[1]))->toContain('Expires within 6 months')
        ->and(implode(' ', $w[2]))->toContain('Duplicate of row 2');
});

it('serves warnings through the check endpoint', function () {
    $this->actingAs($this->owner)
        ->postJson('/purchases/check', ['items' => [purchaseItem($this->medicine, ['pack_price' => 999])]])
        ->assertOk()
        ->assertJsonPath('warnings.0.0', 'Purchase price is higher than MRP.');
});

it('pre-fills last purchase values', function () {
    app(PurchaseService::class)->create(purchasePayload($this->supplier, [purchaseItem($this->medicine)]), $this->owner);

    $this->actingAs($this->owner)->getJson("/purchases/last-values/{$this->medicine->id}")
        ->assertOk()
        ->assertJson(['pack_unit' => 'box', 'pack_price' => '200.00', 'mrp' => '250.00', 'supplier_id' => $this->supplier->id]);
});

it('saves and restores a draft, and clears it after saving the purchase', function () {
    $data = ['supplier_id' => (string) $this->supplier->id, 'items' => [['key' => 'r1', 'batch_no' => 'X']]];

    $this->actingAs($this->owner)->putJson('/purchases/draft', ['data' => $data])->assertOk();

    $this->actingAs($this->owner)->get('/purchases/create')
        ->assertInertia(fn (Assert $p) => $p->where('draft.items.0.batch_no', 'X'));

    $this->actingAs($this->owner)->post('/purchases', purchasePayload($this->supplier, [purchaseItem($this->medicine)]));

    expect(PurchaseDraft::query()->count())->toBe(0);
});

it('voids a purchase with reversing movements', function () {
    $p = app(PurchaseService::class)->create(purchasePayload($this->supplier, [purchaseItem($this->medicine)]), $this->owner);

    $this->actingAs($this->owner)->post("/purchases/{$p->id}/void", ['reason' => 'Wrong supplier'])->assertRedirect();

    expect($p->fresh()->status)->toBe('voided')
        ->and(Batch::query()->first()->qty_on_hand)->toBe(0)
        ->and(StockMovement::query()->count())->toBe(2)
        ->and(StockMovement::query()->where('type', MovementType::PurchaseVoid)->value('quantity'))->toBe(-300)
        ->and(app(SupplierAccounts::class)->due($this->supplier))->toBe(0.0);
});

it('refuses to void a purchase whose stock was already sold', function () {
    $p = app(PurchaseService::class)->create(purchasePayload($this->supplier, [purchaseItem($this->medicine)]), $this->owner);
    app(StockLedger::class)->move(Batch::query()->first(), MovementType::Sale, -10);

    $this->actingAs($this->owner)->post("/purchases/{$p->id}/void", ['reason' => 'oops'])->assertSessionHasErrors('general');

    expect($p->fresh()->status)->toBe('completed');
});

it('edits a purchase by reversing it and saving a corrected copy', function () {
    $p = app(PurchaseService::class)->create(purchasePayload($this->supplier, [purchaseItem($this->medicine)]), $this->owner);

    $this->actingAs($this->owner)->post("/purchases/{$p->id}", purchasePayload($this->supplier, [
        purchaseItem($this->medicine, ['pack_qty' => 2]),
    ]))->assertRedirect();

    $new = Purchase::query()->latest('id')->first();

    expect($p->fresh()->status)->toBe('voided')
        ->and($new->replaces_purchase_id)->toBe($p->id)
        ->and(Batch::query()->first()->qty_on_hand)->toBe(200)
        ->and(app(StockLedger::class)->mismatches())->toBe([]);
});

it('records supplier payments that reduce the due', function () {
    app(PurchaseService::class)->create(purchasePayload($this->supplier, [purchaseItem($this->medicine)]), $this->owner);

    $this->actingAs($this->owner)->post("/suppliers/{$this->supplier->id}/payments", [
        'amount' => 250, 'method' => 'bkash', 'paid_on' => now()->toDateString(),
    ])->assertRedirect();

    expect(app(SupplierAccounts::class)->due($this->supplier))->toBe(350.0);
});

it('forbids salesmen from purchases and supplier payments', function () {
    $s = User::factory()->salesman()->create();
    $this->actingAs($s)->get('/purchases')->assertForbidden();
    $this->actingAs($s)->get('/purchases/create')->assertForbidden();
    $this->actingAs($s)->post('/purchases', [])->assertForbidden();
    $this->actingAs($s)->getJson("/purchases/last-values/{$this->medicine->id}")->assertForbidden();
    $this->actingAs($s)->post("/suppliers/{$this->supplier->id}/payments", [])->assertForbidden();
});
