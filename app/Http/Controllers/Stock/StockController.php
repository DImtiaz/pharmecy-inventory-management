<?php

namespace App\Http\Controllers\Stock;

use App\Enums\DosageForm;
use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Category;
use App\Models\Medicine;
use App\Services\SettingsService;
use App\Services\Stock\UnitConverter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Current stock by medicine and by batch, and the expiry view.
 * Purchase prices and cost valuation are only sent to the owner.
 */
class StockController extends Controller
{
    public function __construct(private UnitConverter $units) {}

    public function index(Request $request): Response
    {
        $owner = $this->isOwner();
        $view = $request->query('view') === 'batch' ? 'batch' : 'medicine';
        $filters = $request->only(['q', 'form', 'category_id', 'rack', 'status']);

        if ($view === 'medicine') {
            $page = Medicine::query()->with('category:id,name')->withStock()
                ->where('is_active', true)
                ->search($filters['q'] ?? null)
                ->when($filters['form'] ?? null, fn (Builder $q, $f) => $q->where('dosage_form', $f))
                ->when($filters['category_id'] ?? null, fn (Builder $q, $id) => $q->where('category_id', $id))
                ->when($filters['rack'] ?? null, fn (Builder $q, $r) => $q->where('rack_location', $r))
                ->when(($filters['status'] ?? null) === 'low', fn (Builder $q) => $q->whereRaw(
                    '(select coalesce(sum(qty_on_hand), 0) from batches where batches.medicine_id = medicines.id) <= medicines.reorder_level'
                ))
                ->when(($filters['status'] ?? null) === 'out', fn (Builder $q) => $q->whereRaw(
                    '(select coalesce(sum(qty_on_hand), 0) from batches where batches.medicine_id = medicines.id) = 0'
                ))
                ->when($owner, fn (Builder $q) => $q->withSum(['batches as cost_value' => fn ($b) => $b->where('qty_on_hand', '>', 0)], DB::raw('qty_on_hand * purchase_price')))
                ->withSum(['batches as mrp_value' => fn ($b) => $b->where('qty_on_hand', '>', 0)], DB::raw('qty_on_hand * mrp'))
                ->orderBy('brand_name')->paginate(50)->withQueryString()
                ->through(fn (Medicine $m) => [
                    'id' => $m->id,
                    'medicine' => $m->displayName(),
                    'generic_name' => $m->generic_name,
                    'category' => $m->category?->name,
                    'rack_location' => $m->rack_location,
                    'stock_qty' => (int) $m->stock_qty,
                    'stock_text' => $this->units->describe($m, (int) $m->stock_qty),
                    'reorder_level' => $m->reorder_level,
                    'is_low' => (int) $m->stock_qty <= $m->reorder_level,
                    'mrp_value' => number_format((float) $m->mrp_value, 2, '.', ''),
                    'cost_value' => $owner ? number_format((float) $m->cost_value, 2, '.', '') : null,
                ]);
        } else {
            $page = Batch::query()->with('medicine')->inStock()
                ->join('medicines', 'medicines.id', '=', 'batches.medicine_id')
                ->select('batches.*')
                ->when($filters['q'] ?? null, fn (Builder $q, $term) => $q->where(fn ($w) => $w
                    ->where('medicines.brand_name', 'like', $term.'%')
                    ->orWhere('medicines.generic_name', 'like', $term.'%')
                    ->orWhere('batches.batch_no', 'like', $term.'%')))
                ->when($filters['form'] ?? null, fn (Builder $q, $f) => $q->where('medicines.dosage_form', $f))
                ->when($filters['category_id'] ?? null, fn (Builder $q, $id) => $q->where('medicines.category_id', $id))
                ->when($filters['rack'] ?? null, fn (Builder $q, $r) => $q->where('medicines.rack_location', $r))
                ->when(($filters['status'] ?? null) === 'expired', fn (Builder $q) => $q->expired())
                ->orderBy('medicines.brand_name')->orderBy('batches.expiry_date')
                ->paginate(50)->withQueryString()
                ->through(fn (Batch $b) => $this->batchRow($b, $owner));
        }

        $totals = Batch::query()->inStock()
            ->selectRaw('SUM(qty_on_hand * mrp) as mrp_value'.($owner ? ', SUM(qty_on_hand * purchase_price) as cost_value' : ''))
            ->first();

        return Inertia::render('stock/index', [
            'view' => $view,
            'rows' => $page,
            'filters' => (object) $filters,
            'forms' => DosageForm::values(),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'racks' => Medicine::query()->whereNotNull('rack_location')->distinct()->orderBy('rack_location')->pluck('rack_location'),
            'totals' => [
                'mrp_value' => number_format((float) $totals?->mrp_value, 2, '.', ''),
                'cost_value' => $owner ? number_format((float) $totals?->cost_value, 2, '.', '') : null,
            ],
        ]);
    }

    public function expiry(Request $request, SettingsService $settings): Response
    {
        $owner = $this->isOwner();
        $thresholds = $settings->nearExpiryDays();
        $max = max($thresholds);
        $window = $request->query('window', 'all');
        $today = now()->startOfDay();

        $batches = Batch::query()->with(['medicine', 'supplier:id,name'])->inStock()
            ->whereDate('expiry_date', '<=', $today->copy()->addDays($max)->toDateString())
            ->orderBy('expiry_date')->get();

        $rows = $batches->map(function (Batch $b) use ($owner, $thresholds) {
            $days = $b->daysToExpiry();
            $bucket = 'expired';

            if ($days >= 0) {
                $bucket = (string) collect($thresholds)->sort()->first(fn ($t) => $days <= $t);
            }

            return $this->batchRow($b, $owner) + ['bucket' => $bucket, 'days' => $days];
        });

        $counts = ['expired' => $rows->where('bucket', 'expired')->count()];
        foreach (collect($thresholds)->sort()->values() as $t) {
            $counts[(string) $t] = $rows->where('bucket', (string) $t)->count();
        }

        return Inertia::render('stock/expiry', [
            'rows' => $rows->when($window !== 'all', fn ($c) => $c->where('bucket', $window))->values(),
            'thresholds' => collect($thresholds)->sort()->values(),
            'counts' => $counts,
            'window' => $window,
        ]);
    }

    /** @return array<string, mixed> */
    private function batchRow(Batch $b, bool $owner): array
    {
        return [
            'id' => $b->id,
            'medicine_id' => $b->medicine_id,
            'medicine' => $b->medicine->displayName(),
            'rack_location' => $b->medicine->rack_location,
            'batch_no' => $b->batch_no,
            'expiry_date' => $b->expiry_date->toDateString(),
            'is_expired' => $b->isExpired(),
            'qty_on_hand' => $b->qty_on_hand,
            'stock_text' => $this->units->describe($b->medicine, $b->qty_on_hand),
            'mrp' => $b->mrp,
            'supplier' => $owner ? $b->supplier?->name : null,
            'purchase_price' => $owner ? $b->purchase_price : null,
        ];
    }
}
