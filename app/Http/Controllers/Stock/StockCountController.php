<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Category;
use App\Models\Medicine;
use App\Services\Stock\AdjustmentService;
use App\Services\Stock\UnitConverter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Stock count: choose a rack or category, type physical counts per batch,
 * review differences, post all corrections as one count adjustment.
 */
class StockCountController extends Controller
{
    public function create(Request $request, UnitConverter $units): Response
    {
        $rack = $request->query('rack');
        $categoryId = $request->integer('category_id') ?: null;
        $batches = collect();

        if ($rack || $categoryId) {
            $batches = Batch::query()->with('medicine')
                ->whereHas('medicine', fn ($q) => $q->where('is_active', true)
                    ->when($rack, fn ($m) => $m->where('rack_location', $rack))
                    ->when($categoryId, fn ($m) => $m->where('category_id', $categoryId)))
                ->where(fn ($q) => $q->where('qty_on_hand', '>', 0)->orWhereDate('expiry_date', '>=', now()->toDateString()))
                ->get()
                ->sortBy(fn (Batch $b) => $b->medicine->brand_name.'|'.$b->expiry_date->toDateString())
                ->values()
                ->map(fn (Batch $b) => [
                    'id' => $b->id,
                    'medicine' => $b->medicine->displayName(),
                    'rack_location' => $b->medicine->rack_location,
                    'batch_no' => $b->batch_no,
                    'expiry_date' => $b->expiry_date->toDateString(),
                    'is_expired' => $b->isExpired(),
                    'system_qty' => $b->qty_on_hand,
                    'stock_text' => $units->describe($b->medicine, $b->qty_on_hand),
                    'piece_label' => $b->medicine->pieceLabel(),
                ]);
        }

        return Inertia::render('stock/count', [
            'racks' => Medicine::query()->whereNotNull('rack_location')->distinct()->orderBy('rack_location')->pluck('rack_location'),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'filters' => ['rack' => $rack ?? '', 'category_id' => $categoryId ? (string) $categoryId : ''],
            'batches' => $batches,
        ]);
    }

    public function store(Request $request, AdjustmentService $service): RedirectResponse
    {
        $data = $request->validate([
            'scope' => ['required', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.batch_id' => ['required', 'integer', 'exists:batches,id'],
            'items.*.counted_qty' => ['required', 'integer', 'min:0'],
        ]);

        return $this->attempt(function () use ($data, $request, $service) {
            $adj = $service->create('count', ($data['reason'] ?? null) ?: __('Stock count'), $data['items'], $request->user(), $data['scope']);
            $this->toast(__('Stock count posted as :no.', ['no' => $adj->adjustment_no]));

            return redirect()->route('adjustments.show', $adj);
        });
    }
}
