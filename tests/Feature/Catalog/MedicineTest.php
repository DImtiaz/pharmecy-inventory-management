<?php

use App\Models\Medicine;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->owner()->create();
    $this->salesman = User::factory()->salesman()->create();
});

it('lets the owner create a medicine with barcodes', function () {
    $this->actingAs($this->owner)->post('/medicines', [
        'brand_name' => 'Fevorin', 'generic_name' => 'Paracetamol', 'strength' => '500 mg',
        'dosage_form' => 'tablet', 'barcodes' => '111, 222', 'reorder_level' => 50,
        'units_per_strip' => 10, 'strips_per_box' => 20, 'latest_mrp' => 1.2,
        'prescription_required' => false, 'controlled' => false, 'is_active' => true,
    ])->assertRedirect();

    $m = Medicine::query()->firstOrFail();
    expect($m->barcodes()->pluck('barcode')->sort()->values()->all())->toBe(['111', '222']);
});

it('rejects a barcode that belongs to another medicine', function () {
    $other = Medicine::factory()->create();
    $other->barcodes()->create(['barcode' => '999']);

    $this->actingAs($this->owner)->post('/medicines', [
        'brand_name' => 'X', 'generic_name' => 'Y', 'dosage_form' => 'tablet', 'barcodes' => '999',
        'reorder_level' => 0, 'latest_mrp' => 1,
    ])->assertSessionHasErrors('barcodes');
});

it('does not let a salesman create, edit or delete medicines', function () {
    $m = Medicine::factory()->create();

    $this->actingAs($this->salesman)->get('/medicines/create')->assertForbidden();
    $this->actingAs($this->salesman)->post('/medicines', [])->assertForbidden();
    $this->actingAs($this->salesman)->put("/medicines/{$m->id}", [])->assertForbidden();
    $this->actingAs($this->salesman)->delete("/medicines/{$m->id}")->assertForbidden();
    $this->actingAs($this->salesman)->get('/medicines/import')->assertForbidden();
});

it('lets a salesman view stock and MRP but never purchase prices', function () {
    $m = Medicine::factory()->create();
    stockIn($m, 100, cost: 1.75, mrp: 2.5);

    $this->actingAs($this->salesman)->get("/medicines/{$m->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('medicines/show')
            ->where('batches.0.mrp', '2.50')
            ->missing('batches.0.purchase_price')
            ->where('purchases', []));

    $this->actingAs($this->owner)->get("/medicines/{$m->id}")
        ->assertInertia(fn (Assert $page) => $page->where('batches.0.purchase_price', '1.75'));
});

it('filters the list by low stock', function () {
    $low = Medicine::factory()->create(['reorder_level' => 50]);
    stockIn($low, 10);
    $ok = Medicine::factory()->create(['reorder_level' => 5]);
    stockIn($ok, 100);

    $this->actingAs($this->salesman)->get('/medicines?low_stock=1')
        ->assertInertia(fn (Assert $page) => $page->has('medicines.data', 1)->where('medicines.data.0.id', $low->id));
});

it('searches by generic to show all brands and by exact barcode', function () {
    $a = Medicine::factory()->create(['brand_name' => 'Fevorin', 'generic_name' => 'Paracetamol']);
    $b = Medicine::factory()->create(['brand_name' => 'Paramol', 'generic_name' => 'Paracetamol']);
    $c = Medicine::factory()->create(['brand_name' => 'Gastrocid', 'generic_name' => 'Omeprazole']);
    $c->barcodes()->create(['barcode' => '8941000000028']);

    $res = $this->actingAs($this->salesman)->getJson('/medicines-search?q=paracetamol')->assertOk()->json();
    expect(collect($res)->pluck('id')->sort()->values()->all())->toBe([$a->id, $b->id]);

    $res = $this->actingAs($this->salesman)->getJson('/medicines-search?q=8941000000028')->json();
    expect($res)->toHaveCount(1)->and($res[0]['barcode_match'])->toBeTrue()
        ->and($res[0])->not->toHaveKey('purchase_price');
});
