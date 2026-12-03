<?php

namespace App\Http\Controllers;

use App\Models\CustomerReturn;
use App\Models\Sale;
use App\Services\Accounts\CustomerAccounts;
use App\Services\Returns\CustomerReturnService;
use App\Services\Stock\UnitConverter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CustomerReturnController extends Controller
{
    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q'));

        $page = CustomerReturn::query()->with(['sale:id,invoice_no', 'customer:id,name,phone', 'user:id,name'])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('return_no', 'like', "%{$q}%")
                ->orWhereHas('sale', fn ($s) => $s->where('invoice_no', 'like', "%{$q}%"))))
            ->latest('id')->paginate(25)->withQueryString()
            ->through(fn (CustomerReturn $r) => [
                'id' => $r->id,
                'return_no' => $r->return_no,
                'date' => $r->return_date->toDateString(),
                'invoice_no' => $r->sale?->invoice_no,
                'sale_id' => $r->sale_id,
                'customer' => $r->customer?->name,
                'refund_method' => $r->refund_method,
                'total' => $r->total_amount,
                'user' => $r->user?->name,
            ]);

        return Inertia::render('customer-returns/index', ['returns' => $page, 'filters' => ['q' => $q]]);
    }

    public function create(Sale $sale, UnitConverter $units, CustomerAccounts $accounts): Response|RedirectResponse
    {
        if ($sale->isVoided()) {
            $this->toast(__('A voided sale cannot be returned.'), 'error');

            return back();
        }

        $sale->load(['items.medicine', 'customer']);

        return Inertia::render('customer-returns/create', [
            'sale' => [
                'id' => $sale->id,
                'invoice_no' => $sale->invoice_no,
                'sold_at' => $sale->sold_at->toISOString(),
                'customer' => $sale->customer ? [
                    'id' => $sale->customer->id, 'name' => $sale->customer->name,
                    'due' => number_format($accounts->due($sale->customer), 2, '.', ''),
                ] : null,
                'items' => $sale->items->map(fn ($i) => [
                    'id' => $i->id,
                    'medicine' => $i->medicine->displayName(),
                    'piece_label' => $i->medicine->pieceLabel(),
                    'sold_text' => $units->describe($i->medicine, $i->quantity),
                    'quantity' => $i->quantity,
                    'returnable' => $i->quantity - $i->returned_qty,
                    'unit_price' => number_format((float) $i->line_total / max(1, $i->quantity), 2, '.', ''),
                ]),
            ],
        ]);
    }

    public function store(Request $request, Sale $sale, CustomerReturnService $service): RedirectResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:0'],
            'items.*.damaged' => ['boolean'],
            'refund_method' => ['required', Rule::in(['cash', 'baki_adjust'])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->attempt(function () use ($sale, $data, $request, $service) {
            $return = $service->create($sale, $data['items'], $data['refund_method'], $data['note'] ?? null, $request->user());
            $this->toast(__('Return :no saved. Refund :amount.', ['no' => $return->return_no, 'amount' => $return->total_amount]));

            return redirect()->route('customer-returns.show', $return);
        });
    }

    public function show(CustomerReturn $customerReturn): Response
    {
        $r = $customerReturn->load(['sale:id,invoice_no', 'customer:id,name,phone', 'user:id,name', 'items.medicine', 'items.batch']);

        return Inertia::render('customer-returns/show', ['return' => [
            'id' => $r->id,
            'return_no' => $r->return_no,
            'date' => $r->return_date->toDateString(),
            'sale' => ['id' => $r->sale_id, 'invoice_no' => $r->sale?->invoice_no],
            'customer' => $r->customer ? ['id' => $r->customer->id, 'name' => $r->customer->name] : null,
            'refund_method' => $r->refund_method,
            'total' => $r->total_amount,
            'note' => $r->note,
            'user' => $r->user?->name,
            'items' => $r->items->map(fn ($i) => [
                'id' => $i->id,
                'medicine' => $i->medicine->displayName(),
                'batch_no' => $i->batch->batch_no,
                'quantity' => $i->quantity,
                'unit_price' => $i->unit_price,
                'line_total' => $i->line_total,
                'damaged' => $i->damaged,
            ]),
        ]]);
    }
}
