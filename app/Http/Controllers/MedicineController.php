<?php

namespace App\Http\Controllers;

use App\Enums\DosageForm;
use App\Http\Requests\MedicineRequest;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\Medicine;
use App\Models\MedicineBarcode;
use App\Models\PurchaseItem;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Presenters\MedicinePresenter;
use App\Presenters\MovementPresenter;
use App\Services\Catalog\MedicineService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MedicineController extends Controller
{
    public function __construct(private MedicinePresenter $presenter) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['q', 'form', 'manufacturer_id', 'rx', 'low_stock', 'inactive']);

        $page = Medicine::query()
            ->with(['manufacturer:id,name', 'category:id,name'])
            ->withStock()
            ->search($filters['q'] ?? null)
            ->when($filters['form'] ?? null, fn (Builder $q, $f) => $q->where('dosage_form', $f))
            ->when($filters['manufacturer_id'] ?? null, fn (Builder $q, $id) => $q->where('manufacturer_id', $id))
            ->when(($filters['rx'] ?? null) === '1', fn (Builder $q) => $q->where('prescription_required', true))
            ->when(($filters['low_stock'] ?? null) === '1', fn (Builder $q) => $q->whereRaw(
                '(select coalesce(sum(qty_on_hand), 0) from batches where batches.medicine_id = medicines.id) <= medicines.reorder_level'
            ))
            ->when(($filters['inactive'] ?? null) !== '1', fn (Builder $q) => $q->where('is_active', true))
            ->orderBy('brand_name')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Medicine $m) => $this->presenter->row($m));

        return Inertia::render('medicines/index', [
            'medicines' => $page,
            'filters' => (object) $filters,
            'forms' => DosageForm::values(),
            'manufacturers' => Manufacturer::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Autocomplete for POS and purchase entry: brand, generic or barcode.
     * Exact barcode match returns that single medicine (scanner input).
     */
    public function search(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q'));

        if ($term === '') {
            return response()->json([]);
        }

        $barcodeId = MedicineBarcode::query()->where('barcode', $term)->value('medicine_id');

        $query = Medicine::query()
            ->with('manufacturer:id,name')
            ->withStock()
            ->where('is_active', true);

        $medicines = $barcodeId
            ? $query->whereKey($barcodeId)->get()
            : $query->search($term)->orderBy('brand_name')->limit(20)->get();

        return response()->json($medicines->map(
            fn (Medicine $m) => $this->presenter->searchResult($m, $barcodeId === $m->id)
        ));
    }

    public function create(): Response
    {
        return Inertia::render('medicines/form', $this->formProps(null));
    }

    public function store(MedicineRequest $request, MedicineService $service): RedirectResponse
    {
        $medicine = $service->save($request->medicineData(), $request->barcodes());
        $this->toast(__('Medicine saved.'));

        return redirect()->route('medicines.show', $medicine);
    }

    public function show(Request $request, Medicine $medicine, MovementPresenter $movements): Response
    {
        $owner = $this->isOwner();
        $medicine->load(['manufacturer:id,name', 'category:id,name', 'barcodes'])->loadSum('batches as stock_qty', 'qty_on_hand');

        $batches = $medicine->batches()->with('supplier:id,name')
            ->where(fn (Builder $q) => $q->where('qty_on_hand', '!=', 0)->orWhere('created_at', '>=', now()->subMonths(6)))
            ->orderBy('expiry_date')->get()
            ->map(fn ($b) => $this->presenter->batch($b, $medicine, $owner));

        $movementPage = StockMovement::query()->where('medicine_id', $medicine->id)
            ->with(['batch:id,batch_no', 'user:id,name', 'reference'])
            ->latest('id')->paginate(20, pageName: 'mpage')->withQueryString()
            ->through(fn (StockMovement $m) => $movements->row($m));

        $sales = SaleItem::query()->where('medicine_id', $medicine->id)
            ->whereHas('sale', fn ($q) => $q->where('status', 'completed'))
            ->with('sale:id,invoice_no,sold_at')->latest('id')->limit(15)->get()
            ->map(fn (SaleItem $i) => [
                'id' => $i->id,
                'sale_id' => $i->sale_id,
                'invoice_no' => $i->sale->invoice_no,
                'date' => $i->sale->sold_at->toISOString(),
                'quantity' => $i->quantity,
                'line_total' => $i->line_total,
            ]);

        $purchases = $owner ? PurchaseItem::query()->where('medicine_id', $medicine->id)
            ->whereHas('purchase', fn ($q) => $q->where('status', 'completed'))
            ->with('purchase:id,purchase_no,purchase_date,supplier_id', 'purchase.supplier:id,name')
            ->latest('id')->limit(15)->get()
            ->map(fn (PurchaseItem $i) => [
                'id' => $i->id,
                'purchase_id' => $i->purchase_id,
                'purchase_no' => $i->purchase->purchase_no,
                'date' => $i->purchase->purchase_date->toDateString(),
                'supplier' => $i->purchase->supplier?->name,
                'batch_no' => $i->batch_no,
                'quantity' => $i->quantity,
                'unit_cost' => $i->unit_cost,
                'mrp' => $i->mrp,
            ]) : [];

        return Inertia::render('medicines/show', [
            'medicine' => [
                ...$this->presenter->row($medicine),
                'barcodes' => $medicine->barcodes->pluck('barcode'),
                'units_per_strip' => $medicine->units_per_strip,
                'strips_per_box' => $medicine->strips_per_box,
                'piece_label' => $medicine->pieceLabel(),
            ],
            'batches' => $batches,
            'movements' => $movementPage,
            'sales' => $sales,
            'purchases' => $purchases,
        ]);
    }

    public function edit(Medicine $medicine): Response
    {
        return Inertia::render('medicines/form', $this->formProps($medicine));
    }

    public function update(MedicineRequest $request, Medicine $medicine, MedicineService $service): RedirectResponse
    {
        $service->save($request->medicineData(), $request->barcodes(), $medicine);
        $this->toast(__('Medicine updated.'));

        return redirect()->route('medicines.show', $medicine);
    }

    public function destroy(Medicine $medicine): RedirectResponse
    {
        $medicine->delete();
        $this->toast(__('Medicine deleted.'));

        return redirect()->route('medicines.index');
    }

    /** @return array<string, mixed> */
    private function formProps(?Medicine $m): array
    {
        $m?->load('barcodes');

        return [
            'medicine' => $m ? [
                'id' => $m->id,
                'brand_name' => $m->brand_name,
                'generic_name' => $m->generic_name,
                'strength' => (string) $m->strength,
                'dosage_form' => $m->dosage_form->value,
                'manufacturer_id' => (string) ($m->manufacturer_id ?? ''),
                'category_id' => (string) ($m->category_id ?? ''),
                'barcodes' => $m->barcodes->pluck('barcode')->implode(', '),
                'rack_location' => (string) $m->rack_location,
                'reorder_level' => (string) $m->reorder_level,
                'units_per_strip' => (string) ($m->units_per_strip ?? ''),
                'strips_per_box' => (string) ($m->strips_per_box ?? ''),
                'latest_mrp' => (string) $m->latest_mrp,
                'prescription_required' => $m->prescription_required,
                'controlled' => $m->controlled,
                'is_active' => $m->is_active,
            ] : null,
            'forms' => DosageForm::values(),
            'manufacturers' => Manufacturer::query()->orderBy('name')->get(['id', 'name']),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
        ];
    }
}
