<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Database\Seeders\DemoSeeder;

/*
 * Opens every main screen with realistic demo data, as owner and as salesman.
 * Catches 500s, N+1 explosions and missing props that unit tests would not.
 */
it('opens every screen without errors', function () {
    $this->seed(DemoSeeder::class);
    $owner = User::query()->where('email', 'owner@demo.test')->sole();
    $salesman = User::query()->where('email', 'salesman@demo.test')->sole();

    $shared = ['/dashboard', '/pos', '/sales', '/sales/1', '/sales/1/receipt', '/customers', '/customers/1', '/customers/create',
        '/customer-returns', '/medicines', '/medicines/1', '/stock', '/stock?view=batch', '/expiry', '/medicines-search?q=para',
        '/settings/profile', '/sales/1/pdf'];
    $ownerOnly = ['/purchases', '/purchases/create', '/purchases/1', '/suppliers', '/suppliers/1', '/supplier-returns',
        '/supplier-returns/create', '/adjustments', '/adjustments/1', '/adjustments/create', '/stock-counts?rack=B1', '/reorder',
        '/reports', '/reports/profit', '/reports/valuation', '/users', '/shop-settings', '/activity', '/sms-logs', '/backups',
        '/medicines/create', '/medicines/import', '/stock/opening', '/lookups/manufacturers', '/reorder/pdf', '/reports/sales/pdf'];

    foreach ($shared as $url) {
        $this->actingAs($owner)->get($url)->assertOk();
        $this->actingAs($salesman)->get($url)->assertOk();
    }

    foreach ($ownerOnly as $url) {
        $this->actingAs($owner)->get($url)->assertOk();
        expect($this->actingAs($salesman)->get($url)->getStatusCode())->toBe(403, "{$url} must be owner-only");
    }
})->group('slow');

it('never sends purchase prices or profit to salesman pages with real data', function () {
    $this->seed(DemoSeeder::class);
    $salesman = User::query()->where('email', 'salesman@demo.test')->sole();

    foreach (['/dashboard', '/sales/1', '/medicines/1', '/stock?view=batch', '/expiry', '/customers/1', '/medicines-search?q=a'] as $url) {
        $body = $this->actingAs($salesman)->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request())])->getContent();
        foreach (['"purchase_price":"', '"unit_cost"', '"cost_total"', '"profit"', '"cost_value":"', '"today_profit"'] as $needle) {
            expect(str_contains($body, $needle))->toBeFalse("{$url} leaks {$needle}");
        }
    }
})->group('slow');
