<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\StockAdjustment;
use App\Services\Stock\AdjustmentService;
use App\Services\Stock\UnitConverter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdjustmentController extends Controller
{
    public function __construct(private UnitConverter $units) {}

    public function index(Request $request): Response
    {
        $page = StockAdjustment::query()->with('user:id,name')->withCount('items')
            ->when($request->query('type'), fn ($q, $t) => $q->where('type', $t))
            ->latest('id')->paginate(25)->withQueryString()
            ->through(fn (StockAdjustment $a) => [
                'id' => $a->id,
                'adjustment_no' => $a->adjustment_no,
                'date' => $a->adjusted_at->toIso8601String(),
                'type' => $a->type,
                'reason' => $a->reason,
                'scope' => $a->scope,
                'items_count' => $a->items_count,
                'user' => $a->user?->name,
            ]);

        return Inertia::render('adjustments/index', [
            'adjustments' => $page,
            'filters' => (object) $request->only('type'),
            'types' => array_keys(AdjustmentService::TYPES),
        ]);
    }

    public function create(Request $request): Response
    {
        $type = $request->query('type', 'damage');
        $preset = $request->query('batch_id') ? Batch::query()->with('medicine')->find($request->query('batch_id')) : null;

        return Inertia::render('adjustments/create', [
            'type' => in_array($type, ['damage', 'lost', 'expired_writeoff'], true) ? $type : 'damage',
            'preset' => $preset ? $this->batchOption($preset) : null,
            'expiredBatches' => $type === 'expired_writeoff'
                ? Batch::query()->with('medicine')->inStock()->expired()->orderBy('expiry_date')->limit(300)->get()->map(fn ($b) => $this->batchOption($b))
                : [],
        ]);
    }

    /** JSON: in-stock batches of one medicine (to pick for an adjustment). */
    public function batches(int $medicine): JsonResponse
    {
        return response()->json(
            Batch::query()->with('medicine')->where('medicine_id', $medicine)->inStock()->orderBy('expiry_date')->get()
                ->map(fn ($b) => $this->batchOption($b))
        );
    }

    public function store(Request $request, AdjustmentService $service): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['damage', 'lost', 'expired_writeoff'])],
            'reason' => ['required', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.batch_id' => ['required', 'integer', 'exists:batches,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        return $this->attempt(function () use ($data, $request, $service) {
            $items = array_map(fn ($i) => ['batch_id' => (int) $i['batch_id'], 'quantity_change' => (int) $i['quantity']], $data['items']);
            $adj = $service->create($data['type'], $data['reason'], $items, $request->user());
            $this->toast(__('Adjustment :no saved.', ['no' => $adj->adjustment_no]));

            return redirect()->route('adjustments.show', $adj);
        });
    }

    public function show(StockAdjustment $adjustment): Response
    {
        $a = $adjustment->load(['user:id,name', 'items.batch', 'items.medicine']);

        return Inertia::render('adjustments/show', ['adjustment' => [
            'id' => $a->id,
            'adjustment_no' => $a->adjustment_no,
            'date' => $a->adjusted_at->toIso8601String(),
            'type' => $a->type,
            'reason' => $a->reason,
            'scope' => $a->scope,
            'user' => $a->user?->name,
            'cost_change' => number_format($a->items->sum(fn ($i) => $i->quantity_change * (float) $i->unit_cost), 2, '.', ''),
            'items' => $a->items->map(fn ($i) => [
                'id' => $i->id,
                'medicine' => $i->medicine->displayName(),
                'batch_no' => $i->batch->batch_no,
                'expiry_date' => $i->batch->expiry_date->toDateString(),
                'system_qty' => $i->system_qty,
                'counted_qty' => $i->counted_qty,
                'quantity_change' => $i->quantity_change,
                'change_text' => $this->units->describe($i->medicine, abs($i->quantity_change)),
                'unit_cost' => $i->unit_cost,
            ]),
        ]]);
    }

    /** @return array<string, mixed> */
    private function batchOption(Batch $b): array
    {
        return [
            'id' => $b->id,
            'medicine' => $b->medicine->displayName(),
            'batch_no' => $b->batch_no,
            'expiry_date' => $b->expiry_date->toDateString(),
            'is_expired' => $b->isExpired(),
            'qty_on_hand' => $b->qty_on_hand,
            'stock_text' => $this->units->describe($b->medicine, $b->qty_on_hand),
            'piece_label' => $b->medicine->pieceLabel(),
        ];
    }
}
