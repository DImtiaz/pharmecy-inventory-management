<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Supplier;
use App\Models\SupplierReturn;
use App\Services\Returns\SupplierReturnService;
use App\Services\Stock\UnitConverter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SupplierReturnController extends Controller
{
    public function index(): Response
    {
        $page = SupplierReturn::query()->with(['supplier:id,name', 'user:id,name'])->withCount('items')
            ->latest('id')->paginate(25)
            ->through(fn (SupplierReturn $r) => [
                'id' => $r->id,
                'return_no' => $r->return_no,
                'date' => $r->return_date->toDateString(),
                'supplier' => $r->supplier?->name,
                'items_count' => $r->items_count,
                'total' => $r->total_amount,
                'user' => $r->user?->name,
            ]);

        return Inertia::render('supplier-returns/index', ['returns' => $page]);
    }

    public function create(Request $request, UnitConverter $units): Response
    {
        $supplierId = $request->integer('supplier_id') ?: null;
        $onlyExpired = $request->query('expired') === '1';

        $batches = Batch::query()->with(['medicine', 'supplier:id,name'])->inStock()
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->when($onlyExpired, fn ($q) => $q->expired())
            ->when($request->query('batch_id'), fn ($q, $id) => $q->whereKey($id))
            ->orderBy('expiry_date')->limit(300)->get()
            ->map(fn (Batch $b) => [
                'id' => $b->id,
                'medicine' => $b->medicine->displayName(),
                'batch_no' => $b->batch_no,
                'expiry_date' => $b->expiry_date->toDateString(),
                'is_expired' => $b->isExpired(),
                'qty_on_hand' => $b->qty_on_hand,
                'stock_text' => $units->describe($b->medicine, $b->qty_on_hand),
                'purchase_price' => $b->purchase_price,
                'supplier_id' => $b->supplier_id,
                'supplier' => $b->supplier?->name,
            ]);

        return Inertia::render('supplier-returns/create', [
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'batches' => $batches,
            'filters' => ['supplier_id' => $supplierId ? (string) $supplierId : '', 'expired' => $onlyExpired ? '1' : ''],
            'reasons' => SupplierReturnService::REASONS,
        ]);
    }

    public function store(Request $request, SupplierReturnService $service): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.batch_id' => ['required', 'integer', 'exists:batches,id'],
            'items.*.quantity' => ['required', 'integer', 'min:0'],
            'items.*.reason' => ['required', Rule::in(SupplierReturnService::REASONS)],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->attempt(function () use ($data, $request, $service) {
            $return = $service->create(Supplier::query()->findOrFail($data['supplier_id']), $data['items'], $data['note'] ?? null, $request->user());
            $this->toast(__('Supplier return :no saved (:amount).', ['no' => $return->return_no, 'amount' => $return->total_amount]));

            return redirect()->route('supplier-returns.show', $return);
        });
    }

    public function show(SupplierReturn $supplierReturn): Response
    {
        $r = $supplierReturn->load(['supplier:id,name', 'user:id,name', 'items.medicine', 'items.batch']);

        return Inertia::render('supplier-returns/show', ['return' => [
            'id' => $r->id,
            'return_no' => $r->return_no,
            'date' => $r->return_date->toDateString(),
            'supplier' => ['id' => $r->supplier_id, 'name' => $r->supplier?->name],
            'total' => $r->total_amount,
            'note' => $r->note,
            'user' => $r->user?->name,
            'items' => $r->items->map(fn ($i) => [
                'id' => $i->id,
                'medicine' => $i->medicine->displayName(),
                'batch_no' => $i->batch->batch_no,
                'expiry_date' => $i->batch->expiry_date->toDateString(),
                'quantity' => $i->quantity,
                'unit_cost' => $i->unit_cost,
                'line_total' => $i->line_total,
                'reason' => $i->reason,
            ]),
        ]]);
    }
}
