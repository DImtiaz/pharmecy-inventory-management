<?php

use App\Models\Supplier;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('creates a supplier with BD phone validation', function () {
    $owner = User::factory()->owner()->create();

    $this->actingAs($owner)->post('/suppliers', ['name' => 'Depot', 'phone' => '12345'])
        ->assertSessionHasErrors('phone');

    $this->actingAs($owner)->post('/suppliers', ['name' => 'Depot', 'phone' => '01712345678'])
        ->assertRedirect();

    expect(Supplier::query()->first())->phone->toBe('01712345678')->opening_due->toBe('0.00');
});

it('shows opening due in the supplier list due', function () {
    $owner = User::factory()->owner()->create();
    Supplier::factory()->create(['opening_due' => 1500]);

    $this->actingAs($owner)->get('/suppliers')
        ->assertInertia(fn (Assert $p) => $p->where('suppliers.data.0.due', '1500.00')->where('totalDue', '1500.00'));
});

it('hides suppliers from salesmen', function () {
    $this->actingAs(User::factory()->salesman()->create())->get('/suppliers')->assertForbidden();
});
