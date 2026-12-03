<?php

namespace App\Http\Controllers;

use App\Http\Requests\PurchaseRequest;
use App\Models\Medicine;
use App\Models\Purchase;
use App\Models\PurchaseDraft;
use App\Models\Supplier;
use App\Services\Purchasing\PurchaseService;
use App\Services\Purchasing\PurchaseWarnings;
use App\Services\SettingsService;
use App\Services\Stock\UnitConverter;
use App\Support\Expiry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PurchaseController extends Controller
{
    public function __construct(private PurchaseService $purchases) {}

    public function index(Request $request): Response
    {
        $f = $request->only(['q', 'supplier_id', 'from', 'to', 'status']);

        $page = Purchase::query()->with(['supplier:id,name', 'user:id,name'])->withCount('items')
            ->when($f['q'] ?? null, fn (Builder $q, $s) => $q->where(fn ($w) => $w->where('purchase_no', 'like', "%{$s}%")->orWhere('supplier_invoice_no', 'like', "%{$s}%")))
            ->when($f['supplier_id'] ?? null, fn (Builder $q, $id) => $q->where('supplier_id', $id))
            ->when($f['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('purchase_date', '>=', $d))
            ->when($f['to'] ?? null, fn (Builder $q, $d) => $q->whereDate('purchase_date', '<=', $d))
            ->when($f['status'] ?? null, fn (Builder $q, $s) => $q->where('status', $s))
            ->latest('purchase_date')->latest('id')->paginate(25)->withQueryString()
            ->through(fn (Purchase $p) => [
                'id' => $p->id,
                'purchase_no' => $p->purchase_no,
                'supplier_invoice_no' => $p->supplier_invoice_no,
                'supplier' => $p->supplier?->name,
                'date' => $p->purchase_date->toDateString(),
                'items_count' => $p->items_count,
                'total' => $p->total,
                'paid_amount' => $p->paid_amount,
                'status' => $p->status,
                'user' => $p->user?->name,
            ]);

        return Inertia::render('purchases/index', [
            'purchases' => $page,
            'filters' => (object) $f,
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(Request $request): Response
    {
        $draft = PurchaseDraft::query()->where('user_id', $request->user()->id)->first();

        return Inertia::render('purchases/create', [
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name', 'company']),
            'draft' => $draft?->data,
            'draftSavedAt' => $draft?->updated_at?->toISOString(),
            'editing' => null,
            'settings' => [
                'expiry_warning_months' => (int) app(SettingsService::class)->get('purchase_expiry_warning_months', 6),
            ],
        ]);
    }

    public function store(PurchaseRequest $request): RedirectResponse
    {
        return $this->attempt(function () use ($request) {
            $data = $request->validated();
            $data['invoice_photo_path'] = $request->file('invoice_photo')?->store('invoices', 'local');
            $purchase = $this->purchases->create($data, $request->user());
            $this->toast(__('Purchase :no saved.', ['no' => $purchase->purchase_no]));

            return redirect()->route('purchases.show', $purchase);
        });
    }

    public function show(Purchase $purchase, UnitConverter $units): Response
    {
        $purchase->load(['supplier:id,name,phone', 'user:id,name', 'voidedBy:id,name', 'items.medicine', 'payments', 'replaces:id,purchase_no']);
        $replacedBy = Purchase::query()->where('replaces_purchase_id', $purchase->id)->first(['id', 'purchase_no']);

        return Inertia::render('purchases/show', [
            'purchase' => [
                'id' => $purchase->id,
                'purchase_no' => $purchase->purchase_no,
                'supplier' => $purchase->supplier ? ['id' => $purchase->supplier->id, 'name' => $purchase->supplier->name, 'phone' => $purchase->supplier->phone] : null,
                'supplier_invoice_no' => $purchase->supplier_invoice_no,
                'date' => $purchase->purchase_date->toDateString(),
                'subtotal' => $purchase->subtotal,
                'discount' => $purchase->discount,
                'total' => $purchase->total,
                'paid_amount' => $purchase->paid_amount,
                'note' => $purchase->note,
                'status' => $purchase->status,
                'user' => $purchase->user?->name,
                'created_at' => $purchase->created_at?->toISOString(),
                'voided_at' => $purchase->voided_at?->toISOString(),
                'voided_by' => $purchase->voidedBy?->name,
                'void_reason' => $purchase->void_reason,
                'has_photo' => $purchase->invoice_photo_path !== null,
                'replaces' => $purchase->replaces ? ['id' => $purchase->replaces->id, 'purchase_no' => $purchase->replaces->purchase_no] : null,
                'replaced_by' => $replacedBy ? ['id' => $replacedBy->id, 'purchase_no' => $replacedBy->purchase_no] : null,
                'items' => $purchase->items->map(fn ($i) => [
                    'id' => $i->id,
                    'medicine_id' => $i->medicine_id,
                    'medicine' => $i->medicine->displayName(),
                    'batch_no' => $i->batch_no,
                    'expiry_date' => $i->expiry_date->toDateString(),
                    'pack_unit' => $i->pack_unit,
                    'pack_qty' => $i->pack_qty,
                    'bonus_qty' => $i->bonus_qty,
                    'quantity_text' => $units->describe($i->medicine, $i->quantity),
                    'pack_price' => $i->pack_price,
                    'unit_cost' => $i->unit_cost,
                    'mrp' => $i->mrp,
                    'line_total' => $i->line_total,
                ]),
                'payments' => $purchase->payments->map(fn ($p) => [
                    'id' => $p->id, 'amount' => $p->amount, 'method' => $p->method, 'date' => $p->paid_on->toDateString(),
                ]),
            ],
        ]);
    }

    public function edit(Purchase $purchase, UnitConverter $units): Response|RedirectResponse
    {
        if ($purchase->isVoided()) {
            $this->toast(__('A voided purchase cannot be edited.'), 'error');

            return back();
        }

        $purchase->load('items.medicine.manufacturer');

        return Inertia::render('purchases/create', [
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name', 'company']),
            'draft' => [
                'supplier_id' => (string) $purchase->supplier_id,
                'supplier_invoice_no' => (string) $purchase->supplier_invoice_no,
                'purchase_date' => $purchase->purchase_date->toDateString(),
                'discount' => (string) $purchase->discount,
                'paid_amount' => '0',
                'payment_method' => 'cash',
                'note' => (string) $purchase->note,
                'items' => $purchase->items->map(fn ($i) => [
                    'key' => 'e'.$i->id,
                    'medicine' => [
                        'id' => $i->medicine_id,
                        'brand_name' => $i->medicine->brand_name,
                        'generic_name' => $i->medicine->generic_name,
                        'strength' => $i->medicine->strength,
                        'piece_label' => $i->medicine->pieceLabel(),
                        'units' => $units->availableUnits($i->medicine),
                    ],
                    'batch_no' => $i->batch_no,
                    'expiry' => Expiry::format($i->expiry_date),
                    'mfg_date' => $i->mfg_date ? $i->mfg_date->format('m/y') : '',
                    'pack_unit' => $i->pack_unit,
                    'pack_qty' => (string) $i->pack_qty,
                    'bonus_qty' => (string) $i->bonus_qty,
                    'pack_price' => (string) $i->pack_price,
                    'mrp' => number_format((float) $i->mrp * $units->piecesPer($i->medicine, $i->pack_unit), 2, '.', ''),
                ])->all(),
            ],
            'draftSavedAt' => null,
            'editing' => ['id' => $purchase->id, 'purchase_no' => $purchase->purchase_no, 'paid_amount' => $purchase->paid_amount],
            'settings' => [
                'expiry_warning_months' => (int) app(SettingsService::class)->get('purchase_expiry_warning_months', 6),
            ],
        ]);
    }

    public function update(PurchaseRequest $request, Purchase $purchase): RedirectResponse
    {
        return $this->attempt(function () use ($request, $purchase) {
            $data = $request->validated();

            if ($request->hasFile('invoice_photo')) {
                $data['invoice_photo_path'] = $request->file('invoice_photo')->store('invoices', 'local');
            }

            $new = $this->purchases->replace($purchase, $data, $request->user());
            $this->toast(__('Purchase corrected: :old was reversed and :new saved.', ['old' => $purchase->purchase_no, 'new' => $new->purchase_no]));

            return redirect()->route('purchases.show', $new);
        });
    }

    public function void(Request $request, Purchase $purchase): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);

        return $this->attempt(function () use ($request, $purchase, $data) {
            $this->purchases->void($purchase, $request->user(), $data['reason']);
            $this->toast(__('Purchase voided. Stock reversed.'));

            return redirect()->route('purchases.show', $purchase);
        });
    }

    public function photo(Purchase $purchase): StreamedResponse
    {
        abort_unless($purchase->invoice_photo_path && Storage::disk('local')->exists($purchase->invoice_photo_path), 404);

        return Storage::disk('local')->response($purchase->invoice_photo_path);
    }

    /** Live warnings for the entry grid and the review step. */
    public function check(Request $request, PurchaseWarnings $warnings): JsonResponse
    {
        $items = $request->validate(['items' => ['array', 'max:300']])['items'] ?? [];

        return response()->json(['warnings' => (object) $warnings->check(array_values($items))]);
    }

    public function lastValues(Medicine $medicine): JsonResponse
    {
        return response()->json($this->purchases->lastValues($medicine));
    }

    public function saveDraft(Request $request): JsonResponse
    {
        $data = $request->validate(['data' => ['required', 'array']])['data'];

        $draft = PurchaseDraft::query()->updateOrCreate(['user_id' => $request->user()->id], ['data' => $data]);

        return response()->json(['saved_at' => $draft->updated_at?->toISOString()]);
    }

    public function discardDraft(Request $request): RedirectResponse
    {
        PurchaseDraft::query()->where('user_id', $request->user()->id)->delete();

        return redirect()->route('purchases.create');
    }
}
