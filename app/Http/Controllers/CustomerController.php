<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerRequest;
use App\Models\Customer;
use App\Services\Accounts\CustomerAccounts;
use App\Services\Accounts\CustomerPaymentService;
use App\Services\Sms\BakiReminderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function __construct(private CustomerAccounts $accounts) {}

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q'));
        $withDue = $request->query('baki') === '1';

        $query = $this->accounts->withDue(Customer::query())
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "{$q}%")));

        if ($withDue) {
            $query = Customer::query()->fromSub($query, 'customers')->where('due', '>', 0);
        }

        $page = $query->orderBy($withDue ? 'due' : 'name', $withDue ? 'desc' : 'asc')->paginate(25)->withQueryString()
            ->through(fn ($c) => $this->row($c));

        return Inertia::render('customers/index', [
            'customers' => $page,
            'filters' => ['q' => $q, 'baki' => $withDue ? '1' : ''],
            'totalDue' => number_format($this->accounts->totalDue(), 2, '.', ''),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('customers/form', ['customer' => null]);
    }

    public function store(CustomerRequest $request): RedirectResponse
    {
        $customer = Customer::query()->create($request->validated());
        $this->toast(__('Customer saved.'));

        return redirect()->route('customers.show', $customer);
    }

    public function show(Customer $customer): Response
    {
        $sales = $customer->sales()->latest('sold_at')->limit(100)->get()->map(fn ($s) => [
            'id' => $s->id, 'invoice_no' => $s->invoice_no, 'date' => $s->sold_at->toISOString(),
            'total' => $s->total, 'due_amount' => $s->due_amount, 'status' => $s->status,
        ]);
        $payments = $customer->payments()->with('user:id,name')->latest('paid_on')->latest('id')->limit(100)->get()->map(fn ($p) => [
            'id' => $p->id, 'date' => $p->paid_on->toDateString(), 'amount' => $p->amount,
            'method' => $p->method, 'note' => $p->note, 'user' => $p->user?->name,
        ]);
        $returns = $customer->returns()->latest('id')->limit(100)->get()->map(fn ($r) => [
            'id' => $r->id, 'return_no' => $r->return_no, 'date' => $r->return_date->toDateString(),
            'total' => $r->total_amount, 'refund_method' => $r->refund_method,
        ]);

        return Inertia::render('customers/show', [
            'customer' => [
                ...$this->row($customer),
                'due' => number_format($this->accounts->due($customer), 2, '.', ''),
                'notes' => $customer->notes,
                'total_bought' => number_format((float) $customer->sales()->where('status', 'completed')->sum('total'), 2, '.', ''),
            ],
            'sales' => $sales,
            'payments' => $payments,
            'returns' => $returns,
        ]);
    }

    public function edit(Customer $customer): Response
    {
        return Inertia::render('customers/form', ['customer' => [
            'id' => $customer->id, 'name' => $customer->name, 'phone' => $customer->phone,
            'address' => (string) $customer->address, 'notes' => (string) $customer->notes,
        ]]);
    }

    public function update(CustomerRequest $request, Customer $customer): RedirectResponse
    {
        $customer->update($request->validated());
        $this->toast(__('Customer updated.'));

        return redirect()->route('customers.show', $customer);
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        if ($this->accounts->due($customer) > 0) {
            $this->toast(__('This customer still has baki; cannot delete.'), 'error');

            return back();
        }

        $customer->delete();
        $this->toast(__('Customer deleted.'));

        return redirect()->route('customers.index');
    }

    public function pay(Request $request, Customer $customer, CustomerPaymentService $service): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', Rule::in(['cash', 'bkash', 'nagad', 'card', 'bank'])],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->attempt(function () use ($customer, $data, $request, $service) {
            $payment = $service->receive($customer, $data, $request->user());
            $this->toast(__('Baki payment of :amount received.', ['amount' => $payment->amount]));

            return back();
        }, 'amount');
    }

    /** @return array<string, mixed> */
    private function row(Customer $c): array
    {
        return [
            'id' => $c->id,
            'name' => $c->name,
            'phone' => $c->phone,
            'address' => $c->address,
            'due' => number_format((float) ($c->due ?? 0), 2, '.', ''),
        ];
    }

    public function remind(Request $request, Customer $customer, BakiReminderService $reminders): RedirectResponse
    {
        return $this->attempt(function () use ($request, $customer, $reminders) {
            $reminders->send($customer, $request->user()->id);
            $this->toast(__('Reminder logged for :phone.', ['phone' => $customer->phone]));

            return back();
        });
    }
}
