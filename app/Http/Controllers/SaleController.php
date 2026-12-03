<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\User;
use App\Services\Documents\PdfRenderer;
use App\Services\Sales\SaleService;
use App\Services\Stock\UnitConverter;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class SaleController extends Controller
{
    public function index(Request $request): Response
    {
        $f = $request->only(['q', 'from', 'to', 'method', 'user_id', 'status']);

        $query = Sale::query()->with(['customer:id,name,phone', 'user:id,name', 'payments:id,sale_id,method'])
            ->when($f['q'] ?? null, fn (Builder $q, $s) => $q->where(fn ($w) => $w->where('invoice_no', 'like', "%{$s}%")
                ->orWhereHas('customer', fn ($c) => $c->where('phone', 'like', "%{$s}%")->orWhere('name', 'like', "%{$s}%"))))
            ->when($f['from'] ?? null, fn (Builder $q, $d) => $q->where('sold_at', '>=', $d.' 00:00:00'))
            ->when($f['to'] ?? null, fn (Builder $q, $d) => $q->where('sold_at', '<=', $d.' 23:59:59'))
            ->when($f['method'] ?? null, fn (Builder $q, $m) => $q->whereHas('payments', fn ($p) => $p->where('method', $m)))
            ->when($f['user_id'] ?? null, fn (Builder $q, $id) => $q->where('user_id', $id))
            ->when($f['status'] ?? null, fn (Builder $q, $s) => $q->where('status', $s));

        $page = (clone $query)->latest('sold_at')->latest('id')->paginate(25)->withQueryString()
            ->through(fn (Sale $s) => [
                'id' => $s->id,
                'invoice_no' => $s->invoice_no,
                'sold_at' => $s->sold_at->toISOString(),
                'customer' => $s->customer ? $s->customer->name.' ('.$s->customer->phone.')' : null,
                'user' => $s->user?->name,
                'total' => $s->total,
                'due_amount' => $s->due_amount,
                'methods' => $s->payments->pluck('method')->unique()->values(),
                'status' => $s->status,
            ]);

        return Inertia::render('sales/index', [
            'sales' => $page,
            'filters' => (object) $f,
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'summary' => [
                'count' => (clone $query)->where('status', 'completed')->count(),
                'total' => number_format((float) (clone $query)->where('status', 'completed')->sum('total'), 2, '.', ''),
            ],
        ]);
    }

    public function show(Request $request, Sale $sale, UnitConverter $units): Response
    {
        $owner = $request->user()->isOwner();
        $sale->load(['customer', 'user:id,name', 'voidedBy:id,name', 'items.medicine', 'items.batches.batch', 'payments', 'returns.items', 'returns.user:id,name']);

        return Inertia::render('sales/show', [
            'sale' => [
                'id' => $sale->id,
                'invoice_no' => $sale->invoice_no,
                'sold_at' => $sale->sold_at->toISOString(),
                'customer' => $sale->customer ? ['id' => $sale->customer->id, 'name' => $sale->customer->name, 'phone' => $sale->customer->phone] : null,
                'user' => $sale->user?->name,
                'subtotal' => $sale->subtotal,
                'discount_total' => $sale->discount_total,
                'total' => $sale->total,
                'paid_amount' => $sale->paid_amount,
                'change_amount' => $sale->change_amount,
                'due_amount' => $sale->due_amount,
                'status' => $sale->status,
                'voided_at' => $sale->voided_at?->toISOString(),
                'voided_by' => $sale->voidedBy?->name,
                'void_reason' => $sale->void_reason,
                // Owner only: the key is left out entirely for salesmen.
                ...($owner ? ['profit' => number_format((float) $sale->total - (float) $sale->cost_total, 2, '.', '')] : []),
                'items' => $sale->items->map(fn ($i) => [
                    'id' => $i->id,
                    'medicine_id' => $i->medicine_id,
                    'medicine' => $i->medicine->displayName(),
                    'unit' => $i->unit,
                    'unit_qty' => $i->unit_qty,
                    'quantity' => $i->quantity,
                    'quantity_text' => $units->describe($i->medicine, $i->quantity),
                    'returned_qty' => $i->returned_qty,
                    'mrp' => $i->mrp,
                    'gross' => $i->gross,
                    'discount_amount' => $i->discount_amount,
                    'line_total' => $i->line_total,
                    'batches' => $i->batches->map(fn ($b) => [
                        'batch_no' => $b->batch->batch_no,
                        'expiry_date' => $b->batch->expiry_date->toDateString(),
                        'quantity' => $b->quantity,
                    ]),
                ]),
                'payments' => $sale->payments->map(fn ($p) => ['method' => $p->method, 'amount' => $p->amount, 'reference' => $p->reference]),
                'returns' => $sale->returns->map(fn ($r) => [
                    'id' => $r->id, 'return_no' => $r->return_no, 'date' => $r->return_date->toDateString(),
                    'total' => $r->total_amount, 'refund_method' => $r->refund_method, 'user' => $r->user?->name,
                ]),
            ],
        ]);
    }

    public function receipt(Sale $sale, PdfRenderer $pdf): View
    {
        $sale->load(['customer', 'user:id,name', 'items.medicine', 'payments']);

        return view('print.receipt', ['sale' => $sale] + $pdf->common());
    }

    public function pdf(Sale $sale, PdfRenderer $pdf): HttpResponse
    {
        $sale->load(['customer', 'user:id,name', 'items.medicine', 'payments']);

        return $pdf->download('pdf.sale', ['sale' => $sale, 'title' => 'Invoice / চালান', 'subtitle' => $sale->invoice_no], $sale->invoice_no.'.pdf', 'A5');
    }

    public function void(Request $request, Sale $sale, SaleService $sales): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);

        return $this->attempt(function () use ($request, $sale, $sales, $data) {
            $sales->void($sale, $request->user(), $data['reason']);
            $this->toast(__('Sale voided. Stock returned to the same batches.'));

            return redirect()->route('sales.show', $sale);
        });
    }
}
