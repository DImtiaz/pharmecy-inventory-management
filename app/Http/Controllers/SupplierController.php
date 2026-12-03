<?php

namespace App\Http\Controllers;

use App\Http\Requests\SupplierRequest;
use App\Models\Supplier;
use App\Services\Accounts\SupplierAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends Controller
{
    public function __construct(private SupplierAccounts $accounts) {}

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q'));

        $page = $this->accounts->withDue(Supplier::query())
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")
                ->orWhere('company', 'like', "%{$q}%")->orWhere('phone', 'like', "{$q}%")))
            ->orderBy('name')->paginate(25)->withQueryString()
            ->through(fn (Supplier $s) => $this->row($s));

        return Inertia::render('suppliers/index', [
            'suppliers' => $page,
            'filters' => ['q' => $q],
            'totalDue' => number_format($this->accounts->totalDue(), 2, '.', ''),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('suppliers/form', ['supplier' => null]);
    }

    public function store(SupplierRequest $request): RedirectResponse
    {
        $supplier = Supplier::query()->create($request->validated());
        $this->toast(__('Supplier saved.'));

        return redirect()->route('suppliers.show', $supplier);
    }

    public function show(Supplier $supplier): Response
    {
        $purchases = $supplier->purchases()->latest('purchase_date')->latest('id')->limit(50)->get()
            ->map(fn ($p) => [
                'id' => $p->id, 'purchase_no' => $p->purchase_no, 'supplier_invoice_no' => $p->supplier_invoice_no,
                'date' => $p->purchase_date->toDateString(), 'total' => $p->total, 'status' => $p->status,
            ]);
        $payments = $supplier->payments()->with('user:id,name')->latest('paid_on')->latest('id')->limit(50)->get()
            ->map(fn ($p) => [
                'id' => $p->id, 'date' => $p->paid_on->toDateString(), 'amount' => $p->amount,
                'method' => $p->method, 'note' => $p->note, 'user' => $p->user?->name,
            ]);
        $returns = $supplier->returns()->latest('return_date')->latest('id')->limit(50)->get()
            ->map(fn ($r) => [
                'id' => $r->id, 'return_no' => $r->return_no, 'date' => $r->return_date->toDateString(),
                'total' => $r->total_amount, 'note' => $r->note,
            ]);

        return Inertia::render('suppliers/show', [
            'supplier' => [
                ...$this->row($supplier),
                'notes' => $supplier->notes,
                'opening_due' => $supplier->opening_due,
                'due' => number_format($this->accounts->due($supplier), 2, '.', ''),
            ],
            'purchases' => $purchases,
            'payments' => $payments,
            'returns' => $returns,
        ]);
    }

    public function edit(Supplier $supplier): Response
    {
        return Inertia::render('suppliers/form', ['supplier' => [
            'id' => $supplier->id,
            'name' => $supplier->name,
            'company' => (string) $supplier->company,
            'phone' => (string) $supplier->phone,
            'address' => (string) $supplier->address,
            'opening_due' => (string) $supplier->opening_due,
            'notes' => (string) $supplier->notes,
        ]]);
    }

    public function update(SupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($request->validated());
        $this->toast(__('Supplier updated.'));

        return redirect()->route('suppliers.show', $supplier);
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        $supplier->delete();
        $this->toast(__('Supplier deleted.'));

        return redirect()->route('suppliers.index');
    }

    /** @return array<string, mixed> */
    private function row(Supplier $s): array
    {
        return [
            'id' => $s->id,
            'name' => $s->name,
            'company' => $s->company,
            'phone' => $s->phone,
            'address' => $s->address,
            'due' => number_format((float) ($s->due ?? 0), 2, '.', ''),
        ];
    }
}
