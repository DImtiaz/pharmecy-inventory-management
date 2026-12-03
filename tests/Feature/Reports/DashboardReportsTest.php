<?php

use App\Models\Customer;
use App\Models\Medicine;
use App\Models\User;
use App\Services\AlertService;
use App\Services\Reports\ReportService;
use App\Services\Sales\SaleService;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->owner()->create();
    $this->salesman = User::factory()->salesman()->create();
    $this->medicine = Medicine::factory()->create(['units_per_strip' => 10, 'strips_per_box' => 10, 'reorder_level' => 0]);
});

function reportSale(Medicine $m, int $pieces, User $u, array $payments = [['method' => 'cash', 'amount' => 99999]], ?int $customerId = null)
{
    return app(SaleService::class)->create([
        'items' => [['medicine_id' => $m->id, 'unit' => 'piece', 'unit_qty' => $pieces]],
        'payments' => $payments,
        'customer_id' => $customerId,
    ], $u);
}

it('computes profit from each batch purchase price', function () {
    stockIn($this->medicine, 5, now()->addMonths(6)->endOfMonth()->toDateString(), 'CHEAP', cost: 1.00, mrp: 3.00);
    stockIn($this->medicine, 5, now()->addYear()->endOfMonth()->toDateString(), 'DEAR', cost: 2.00, mrp: 3.00);

    reportSale($this->medicine, 8, $this->salesman); // 5×1.00 + 3×2.00 = 11 cost, revenue 24

    $r = app(ReportService::class)->run('profit', CarbonImmutable::today(), CarbonImmutable::today());
    expect($r['totals']['revenue'])->toEqual(24.0)
        ->and($r['totals']['cost'])->toEqual(11.0)
        ->and($r['totals']['profit'])->toEqual(13.0);
});

it('runs every report and its exports for the owner', function () {
    stockIn($this->medicine, 50, cost: 1.5, mrp: 2.5);
    reportSale($this->medicine, 4, $this->salesman);

    foreach (array_keys(ReportService::REPORTS) as $key) {
        $this->actingAs($this->owner)->get("/reports/{$key}")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('reports/show')->has('result.columns'));
        $this->actingAs($this->owner)->get("/reports/{$key}/csv")->assertOk();
    }
    $this->actingAs($this->owner)->get('/reports/sales/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs($this->owner)->get('/reports/sales?group=month')->assertOk();
    $this->actingAs($this->owner)->get('/reports/nope')->assertNotFound();
});

it('blocks reports for the salesman', function () {
    $this->actingAs($this->salesman)->get('/reports')->assertForbidden();
    $this->actingAs($this->salesman)->get('/reports/profit')->assertForbidden();
    $this->actingAs($this->salesman)->get('/reports/sales/csv')->assertForbidden();
});

it('sends money totals and profit only to the owner dashboard', function () {
    stockIn($this->medicine, 50, cost: 1.5, mrp: 2.5);
    reportSale($this->medicine, 4, $this->salesman);

    $this->actingAs($this->salesman)->get('/dashboard')->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('dashboard')
            ->where('owner', null)
            ->where('alerts.supplier_due', null)
            ->where('today.bills', 1)
            ->missing('recentSales.0.cost_total'));

    $this->actingAs($this->owner)->get('/dashboard')
        ->assertInertia(fn (Assert $p) => $p->where('owner.today_total', 10)
            ->where('owner.today_profit', 4)
            ->has('owner.chart', 30));
});

it('counts alerts for the bell', function () {
    $low = Medicine::factory()->create(['reorder_level' => 100]);
    stockIn($low, 10);
    stockIn($this->medicine, 5, now()->subMonth()->endOfMonth()->toDateString(), 'EXP');
    stockIn($this->medicine, 5, now()->addDays(10)->toDateString(), 'SOON');

    $this->actingAs($this->salesman);
    $summary = app(AlertService::class)->summary(false);
    expect($summary['low_stock'])->toBe(1)
        ->and($summary['near_expiry'])->toBe(1)
        ->and($summary['expired'])->toBe(1)
        ->and(app(AlertService::class)->count())->toBe(3);

    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('alertCount', 3));
});

it('flags baki overdue after 30 days without payment', function () {
    stockIn($this->medicine, 50);
    $customer = Customer::factory()->create();

    $this->travel(-40)->days();
    reportSale($this->medicine, 2, $this->salesman, [['method' => 'baki', 'amount' => 5]], $customer->id);
    $this->travelBack();

    expect(app(AlertService::class)->overdueCustomers())->toHaveCount(1);
});
