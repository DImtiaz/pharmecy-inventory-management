<?php

namespace App\Services\Reports;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\CustomerReturn;
use App\Models\Medicine;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Supplier;
use App\Services\Accounts\CustomerAccounts;
use App\Services\Accounts\SupplierAccounts;
use App\Services\SettingsService;
use App\Services\Stock\UnitConverter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Owner reports. Every report returns the same shape so one screen, one CSV
 * writer and one PDF template can render all of them:
 *   columns: list<{key, label, type: text|money|number|date}>
 *   rows:    list<array<string, scalar|null>>
 *   totals:  array<string, scalar>|null   (keyed like rows)
 *   chart:   optional list<{label, value, value2?}>
 */
class ReportService
{
    public const REPORTS = [
        'sales' => ['title' => 'Sales by day / month', 'dates' => true],
        'profit' => ['title' => 'Profit', 'dates' => true],
        'valuation' => ['title' => 'Stock valuation', 'dates' => false],
        'expiry' => ['title' => 'Expiry report', 'dates' => false],
        'top-selling' => ['title' => 'Top-selling items', 'dates' => true],
        'slow-moving' => ['title' => 'Slow / non-moving items', 'dates' => true],
        'purchases' => ['title' => 'Purchases by supplier', 'dates' => true],
        'supplier-dues' => ['title' => 'Supplier dues', 'dates' => false],
        'customer-dues' => ['title' => 'Customer dues (baki)', 'dates' => false],
        'salesmen' => ['title' => 'Salesman-wise sales', 'dates' => true],
    ];

    public function __construct(
        private UnitConverter $units,
        private SupplierAccounts $supplierAccounts,
        private CustomerAccounts $customerAccounts,
        private SettingsService $settings,
    ) {}

    /** @return array{columns: list<array{key: string, label: string, type: string}>, rows: list<array<string, mixed>>, totals: array<string, mixed>|null, chart?: list<array<string, mixed>>} */
    public function run(string $report, CarbonImmutable $from, CarbonImmutable $to, string $group = 'day'): array
    {
        $from = $from->startOfDay();
        $to = $to->endOfDay();

        return match ($report) {
            'sales' => $this->sales($from, $to, $group),
            'profit' => $this->profit($from, $to, $group),
            'valuation' => $this->valuation(),
            'expiry' => $this->expiry(),
            'top-selling' => $this->topSelling($from, $to),
            'slow-moving' => $this->slowMoving($from, $to),
            'purchases' => $this->purchases($from, $to),
            'supplier-dues' => $this->supplierDues(),
            'customer-dues' => $this->customerDues(),
            'salesmen' => $this->salesmen($from, $to),
            default => throw new InvalidArgumentException('Unknown report.'),
        };
    }

    private function periodExpr(string $column, string $group): string
    {
        $mysql = DB::connection()->getDriverName() === 'mysql';

        return $group === 'month'
            ? ($mysql ? "DATE_FORMAT($column, '%Y-%m')" : "strftime('%Y-%m', $column)")
            : "DATE($column)";
    }

    private function col(string $key, string $label, string $type = 'text'): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type];
    }

    private function sales(CarbonImmutable $from, CarbonImmutable $to, string $group): array
    {
        $period = $this->periodExpr('sold_at', $group);
        $sales = Sale::query()->where('status', 'completed')->whereBetween('sold_at', [$from, $to])
            ->selectRaw("$period as period, COUNT(*) as bills, SUM(subtotal + discount_total) as gross, SUM(discount_total) as discount, SUM(total) as total, SUM(due_amount) as baki")
            ->groupBy('period')->orderBy('period')->get()->keyBy('period');

        $returnPeriod = $this->periodExpr('return_date', $group);
        $returns = CustomerReturn::query()->whereBetween('return_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw("$returnPeriod as period, SUM(total_amount) as returns")->groupBy('period')->pluck('returns', 'period');

        $rows = $sales->keys()->merge($returns->keys())->unique()->sort()->values()->map(function ($p) use ($sales, $returns) {
            $s = $sales[$p] ?? null;
            $r = (float) ($returns[$p] ?? 0);

            return [
                'period' => $p,
                'bills' => (int) ($s->bills ?? 0),
                'gross' => round((float) ($s->gross ?? 0), 2),
                'discount' => round((float) ($s->discount ?? 0), 2),
                'total' => round((float) ($s->total ?? 0), 2),
                'returns' => round($r, 2),
                'net' => round((float) ($s->total ?? 0) - $r, 2),
                'baki' => round((float) ($s->baki ?? 0), 2),
            ];
        })->all();

        return [
            'columns' => [
                $this->col('period', $group === 'month' ? 'Month' : 'Date', $group === 'month' ? 'text' : 'date'),
                $this->col('bills', 'Bills', 'number'),
                $this->col('gross', 'Gross (MRP)', 'money'),
                $this->col('discount', 'Discount', 'money'),
                $this->col('total', 'Sales', 'money'),
                $this->col('returns', 'Returns', 'money'),
                $this->col('net', 'Net sales', 'money'),
                $this->col('baki', 'On baki', 'money'),
            ],
            'rows' => $rows,
            'totals' => $this->sum($rows, ['bills', 'gross', 'discount', 'total', 'returns', 'net', 'baki']),
            'chart' => array_map(fn ($r) => ['label' => $r['period'], 'value' => $r['net']], $rows),
        ];
    }

    private function profit(CarbonImmutable $from, CarbonImmutable $to, string $group): array
    {
        $period = $this->periodExpr('sold_at', $group);
        $sales = Sale::query()->where('status', 'completed')->whereBetween('sold_at', [$from, $to])
            ->selectRaw("$period as period, SUM(total) as revenue, SUM(cost_total) as cost")
            ->groupBy('period')->get()->keyBy('period');
        $returnPeriod = $this->periodExpr('return_date', $group);
        $returns = CustomerReturn::query()->whereBetween('return_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw("$returnPeriod as period, SUM(total_amount) as revenue, SUM(cost_total) as cost")
            ->groupBy('period')->get()->keyBy('period');

        $rows = $sales->keys()->merge($returns->keys())->unique()->sort()->values()->map(function ($p) use ($sales, $returns) {
            $revenue = (float) ($sales[$p]->revenue ?? 0) - (float) ($returns[$p]->revenue ?? 0);
            $cost = (float) ($sales[$p]->cost ?? 0) - (float) ($returns[$p]->cost ?? 0);
            $profit = $revenue - $cost;

            return [
                'period' => $p,
                'revenue' => round($revenue, 2),
                'cost' => round($cost, 2),
                'profit' => round($profit, 2),
                'margin' => $revenue > 0 ? round($profit / $revenue * 100, 1) : 0,
            ];
        })->all();

        $totals = $this->sum($rows, ['revenue', 'cost', 'profit']);
        $totals['margin'] = $totals['revenue'] > 0 ? round($totals['profit'] / $totals['revenue'] * 100, 1) : 0;

        return [
            'columns' => [
                $this->col('period', $group === 'month' ? 'Month' : 'Date', $group === 'month' ? 'text' : 'date'),
                $this->col('revenue', 'Net sales', 'money'),
                $this->col('cost', 'Cost of goods', 'money'),
                $this->col('profit', 'Profit', 'money'),
                $this->col('margin', 'Margin %', 'number'),
            ],
            'rows' => $rows,
            'totals' => $totals,
            'chart' => array_map(fn ($r) => ['label' => $r['period'], 'value' => $r['revenue'], 'value2' => $r['profit']], $rows),
        ];
    }

    private function valuation(): array
    {
        $rows = Medicine::query()->join('batches', 'batches.medicine_id', '=', 'medicines.id')
            ->where('batches.qty_on_hand', '>', 0)
            ->groupBy('medicines.id', 'medicines.brand_name', 'medicines.strength', 'medicines.generic_name')
            ->selectRaw('medicines.id, medicines.brand_name, medicines.strength, medicines.generic_name, SUM(batches.qty_on_hand) as qty, SUM(batches.qty_on_hand * batches.purchase_price) as cost, SUM(batches.qty_on_hand * batches.mrp) as mrp')
            ->orderByDesc('cost')->get()
            ->map(fn ($m) => [
                'medicine' => trim($m->brand_name.' '.$m->strength),
                'generic' => $m->generic_name,
                'qty' => (int) $m->qty,
                'cost' => round((float) $m->cost, 2),
                'mrp' => round((float) $m->mrp, 2),
                'margin' => round((float) $m->mrp - (float) $m->cost, 2),
            ])->all();

        return [
            'columns' => [
                $this->col('medicine', 'Medicine'), $this->col('generic', 'Generic'),
                $this->col('qty', 'Pieces', 'number'), $this->col('cost', 'Value at cost', 'money'),
                $this->col('mrp', 'Value at MRP', 'money'), $this->col('margin', 'Potential margin', 'money'),
            ],
            'rows' => $rows,
            'totals' => $this->sum($rows, ['qty', 'cost', 'mrp', 'margin']),
        ];
    }

    private function expiry(): array
    {
        $max = max($this->settings->nearExpiryDays());
        $rows = Batch::query()->with(['medicine', 'supplier:id,name'])->inStock()
            ->whereDate('expiry_date', '<=', now()->addDays($max)->toDateString())
            ->orderBy('expiry_date')->get()
            ->map(fn (Batch $b) => [
                'medicine' => $b->medicine->displayName(),
                'batch_no' => $b->batch_no,
                'expiry_date' => $b->expiry_date->toDateString(),
                'days' => $b->daysToExpiry(),
                'qty' => $b->qty_on_hand,
                'cost' => round($b->qty_on_hand * (float) $b->purchase_price, 2),
                'supplier' => $b->supplier?->name,
            ])->all();

        return [
            'columns' => [
                $this->col('medicine', 'Medicine'), $this->col('batch_no', 'Batch'), $this->col('expiry_date', 'Expiry', 'date'),
                $this->col('days', 'Days left', 'number'), $this->col('qty', 'Pieces', 'number'),
                $this->col('cost', 'Value at cost', 'money'), $this->col('supplier', 'Supplier'),
            ],
            'rows' => $rows,
            'totals' => $this->sum($rows, ['qty', 'cost']),
        ];
    }

    private function topSelling(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = SaleItem::query()->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('medicines', 'medicines.id', '=', 'sale_items.medicine_id')
            ->where('sales.status', 'completed')->whereBetween('sales.sold_at', [$from, $to])
            ->groupBy('medicines.id', 'medicines.brand_name', 'medicines.strength', 'medicines.generic_name')
            ->selectRaw('medicines.id, medicines.brand_name, medicines.strength, medicines.generic_name, SUM(sale_items.quantity - sale_items.returned_qty) as qty, SUM(sale_items.line_total) as amount, COUNT(DISTINCT sales.id) as bills')
            ->orderByDesc('amount')->limit(50)->get()
            ->map(fn ($m) => [
                'medicine' => trim($m->brand_name.' '.$m->strength),
                'generic' => $m->generic_name,
                'bills' => (int) $m->bills,
                'qty' => (int) $m->qty,
                'amount' => round((float) $m->amount, 2),
            ])->all();

        return [
            'columns' => [
                $this->col('medicine', 'Medicine'), $this->col('generic', 'Generic'), $this->col('bills', 'Bills', 'number'),
                $this->col('qty', 'Pieces sold', 'number'), $this->col('amount', 'Sales', 'money'),
            ],
            'rows' => $rows,
            'totals' => $this->sum($rows, ['qty', 'amount']),
            'chart' => array_map(fn ($r) => ['label' => $r['medicine'], 'value' => $r['amount']], array_slice($rows, 0, 10)),
        ];
    }

    private function slowMoving(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $sold = SaleItem::query()->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'completed')->whereBetween('sales.sold_at', [$from, $to])
            ->groupBy('sale_items.medicine_id')->selectRaw('sale_items.medicine_id, SUM(sale_items.quantity - sale_items.returned_qty) as qty')
            ->pluck('qty', 'medicine_id');
        $lastSale = SaleItem::query()->join('sales', 'sales.id', '=', 'sale_items.sale_id')->where('sales.status', 'completed')
            ->groupBy('sale_items.medicine_id')->selectRaw('sale_items.medicine_id, MAX(sales.sold_at) as last')->pluck('last', 'medicine_id');

        $rows = Medicine::query()->withStock()
            ->withSum(['batches as cost_value' => fn ($q) => $q->where('qty_on_hand', '>', 0)], DB::raw('qty_on_hand * purchase_price'))
            ->whereRaw('(select coalesce(sum(qty_on_hand), 0) from batches where batches.medicine_id = medicines.id) > 0')
            ->get()
            ->map(fn (Medicine $m) => [
                'medicine' => $m->displayName(),
                'stock' => (int) $m->stock_qty,
                'sold' => (int) ($sold[$m->id] ?? 0),
                'last_sale' => isset($lastSale[$m->id]) ? substr((string) $lastSale[$m->id], 0, 10) : null,
                'cost' => round((float) $m->cost_value, 2),
            ])
            ->filter(fn ($r) => $r['sold'] <= max(1, intdiv($r['stock'], 10)))
            ->sortBy([['sold', 'asc'], ['cost', 'desc']])->values()->all();

        return [
            'columns' => [
                $this->col('medicine', 'Medicine'), $this->col('stock', 'In stock (pcs)', 'number'),
                $this->col('sold', 'Sold in period', 'number'), $this->col('last_sale', 'Last sale', 'date'),
                $this->col('cost', 'Stock at cost', 'money'),
            ],
            'rows' => $rows,
            'totals' => $this->sum($rows, ['stock', 'cost']),
        ];
    }

    private function purchases(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = Purchase::query()->join('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
            ->where('purchases.status', 'completed')
            ->whereBetween('purchases.purchase_date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('suppliers.id', 'suppliers.name')
            ->selectRaw('suppliers.name, COUNT(*) as invoices, SUM(purchases.total) as total, SUM(purchases.paid_amount) as paid')
            ->orderByDesc('total')->get()
            ->map(fn ($r) => [
                'supplier' => $r->name,
                'invoices' => (int) $r->invoices,
                'total' => round((float) $r->total, 2),
                'paid' => round((float) $r->paid, 2),
                'unpaid' => round((float) $r->total - (float) $r->paid, 2),
            ])->all();

        return [
            'columns' => [
                $this->col('supplier', 'Supplier'), $this->col('invoices', 'Invoices', 'number'),
                $this->col('total', 'Purchased', 'money'), $this->col('paid', 'Paid at purchase', 'money'), $this->col('unpaid', 'Left unpaid', 'money'),
            ],
            'rows' => $rows,
            'totals' => $this->sum($rows, ['invoices', 'total', 'paid', 'unpaid']),
        ];
    }

    private function supplierDues(): array
    {
        $rows = $this->supplierAccounts->withDue(Supplier::query())->orderBy('name')->get()
            ->filter(fn ($s) => abs((float) $s->due) >= 0.01)
            ->map(fn (Supplier $s) => [
                'supplier' => $s->name,
                'company' => $s->company,
                'phone' => $s->phone,
                'due' => round((float) $s->due, 2),
            ])->sortByDesc('due')->values()->all();

        return [
            'columns' => [$this->col('supplier', 'Supplier'), $this->col('company', 'Company'), $this->col('phone', 'Phone'), $this->col('due', 'Due', 'money')],
            'rows' => $rows,
            'totals' => $this->sum($rows, ['due']),
        ];
    }

    private function customerDues(): array
    {
        $rows = $this->customerAccounts->withDue(Customer::query())->get()
            ->filter(fn ($c) => (float) $c->due >= 0.01)
            ->map(fn (Customer $c) => [
                'customer' => $c->name,
                'phone' => $c->phone,
                'last_sale' => Sale::query()->where('customer_id', $c->id)->where('status', 'completed')->max('sold_at'),
                'due' => round((float) $c->due, 2),
            ])->map(fn ($r) => ['last_sale' => $r['last_sale'] ? substr((string) $r['last_sale'], 0, 10) : null] + $r)
            ->sortByDesc('due')->values()->all();

        return [
            'columns' => [$this->col('customer', 'Customer'), $this->col('phone', 'Phone'), $this->col('last_sale', 'Last sale', 'date'), $this->col('due', 'Baki', 'money')],
            'rows' => $rows,
            'totals' => $this->sum($rows, ['due']),
        ];
    }

    private function salesmen(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = Sale::query()->join('users', 'users.id', '=', 'sales.user_id')
            ->where('sales.status', 'completed')->whereBetween('sales.sold_at', [$from, $to])
            ->groupBy('users.id', 'users.name')
            ->selectRaw('users.name, COUNT(*) as bills, SUM(sales.total) as total, SUM(sales.discount_total) as discount')
            ->orderByDesc('total')->get()
            ->map(fn ($r) => [
                'user' => $r->name,
                'bills' => (int) $r->bills,
                'discount' => round((float) $r->discount, 2),
                'total' => round((float) $r->total, 2),
                'average' => $r->bills ? round((float) $r->total / $r->bills, 2) : 0,
            ])->all();

        return [
            'columns' => [
                $this->col('user', 'User'), $this->col('bills', 'Bills', 'number'), $this->col('discount', 'Discount given', 'money'),
                $this->col('total', 'Sales', 'money'), $this->col('average', 'Average bill', 'money'),
            ],
            'rows' => $rows,
            'totals' => $this->sum($rows, ['bills', 'discount', 'total']),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $keys
     * @return array<string, float|int>
     */
    private function sum(array $rows, array $keys): array
    {
        $totals = [];
        foreach ($keys as $k) {
            $totals[$k] = round(array_sum(array_column($rows, $k)), 2);
        }

        return $totals;
    }
}
