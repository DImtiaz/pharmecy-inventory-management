<?php

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

it('only lets owners pass the owner gate', function () {
    $owner = User::factory()->owner()->create();
    $salesman = User::factory()->salesman()->create();

    expect(Gate::forUser($owner)->allows('owner'))->toBeTrue()
        ->and(Gate::forUser($salesman)->allows('owner'))->toBeFalse();
});

it('blocks login for deactivated users', function () {
    $user = User::factory()->create(['is_active' => false]);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $this->assertGuest();
});

it('logs out a user who is deactivated mid-session', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $user->update(['is_active' => false]);

    $this->get(route('dashboard'))->assertRedirect('/login');
    $this->assertGuest();
});

it('switches the user language and shares Bangla translations', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patch('/locale', ['locale' => 'bn'])->assertRedirect();

    expect($user->fresh()->locale)->toBe('bn');

    $this->actingAs($user->fresh())->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('locale', 'bn')
            ->where('translations.Dashboard', 'ড্যাশবোর্ড'));
});

it('shares the role with the frontend', function () {
    $this->actingAs(User::factory()->salesman()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.role', 'salesman')
            ->where('auth.isOwner', false));
});

it('shows demo credentials only in demo mode', function () {
    config(['pharmacy.demo_mode' => true]);
    $this->get('/login')->assertInertia(fn (Assert $page) => $page->has('demoLogins', 2));

    config(['pharmacy.demo_mode' => false]);
    $this->get('/login')->assertInertia(fn (Assert $page) => $page->has('demoLogins', 0));
});
