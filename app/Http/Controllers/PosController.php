<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaleRequest;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\HeldBill;
use App\Models\Medicine;
use App\Services\Accounts\CustomerAccounts;
use App\Services\Sales\SaleService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PosController extends Controller
{
    public function index(Request $request, SettingsService $settings): Response
    {
        return Inertia::render('pos/index', [
            'maxDiscountPercent' => $request->user()->isOwner() ? null : $settings->maxDiscountPercent(),
            'nearExpiryDays' => max($settings->nearExpiryDays()),
            'heldBills' => $this->heldBills($request),
            'lastSale' => $request->session()->get('last_sale'),
        ]);
    }

    public function store(SaleRequest $request, SaleService $sales): RedirectResponse
    {
        return $this->attempt(function () use ($request, $sales) {
            $sale = $sales->create($request->validated(), $request->user());

            if ($request->filled('held_bill_id')) {
                HeldBill::query()->whereKey($request->integer('held_bill_id'))->where('user_id', $request->user()->id)->delete();
            }

            return redirect()->route('pos')->with('last_sale', [
                'id' => $sale->id,
                'invoice_no' => $sale->invoice_no,
                'total' => $sale->total,
                'change' => $sale->change_amount,
                'due' => $sale->due_amount,
            ]);
        });
    }

    /** Sellable batches of a medicine for the POS (no purchase prices). */
    public function batches(Medicine $medicine): JsonResponse
    {
        $batches = Batch::query()->where('medicine_id', $medicine->id)->sellable()->inStock()
            ->orderBy('expiry_date')->orderBy('id')->get()
            ->map(fn (Batch $b) => [
                'id' => $b->id,
                'batch_no' => $b->batch_no,
                'expiry_date' => $b->expiry_date->toDateString(),
                'mrp' => $b->mrp,
                'qty_on_hand' => $b->qty_on_hand,
                'days_to_expiry' => $b->daysToExpiry(),
            ]);

        $expired = (int) Batch::query()->where('medicine_id', $medicine->id)->expired()->sum('qty_on_hand');

        return response()->json(['batches' => $batches, 'expired_qty' => $expired]);
    }

    public function hold(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'label' => ['nullable', 'string', 'max:100'],
            'data' => ['required', 'array'],
        ]);

        HeldBill::query()->create(['user_id' => $request->user()->id, 'label' => $data['label'] ?? null, 'data' => $data['data']]);
        $this->toast(__('Bill held.'));

        return redirect()->route('pos');
    }

    public function releaseHeld(Request $request, HeldBill $heldBill): RedirectResponse
    {
        abort_unless($heldBill->user_id === $request->user()->id || $request->user()->isOwner(), 403);
        $heldBill->delete();

        return redirect()->route('pos');
    }

    public function customers(Request $request, CustomerAccounts $accounts): JsonResponse
    {
        $q = trim((string) $request->query('q'));

        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $customers = $accounts->withDue(Customer::query())
            ->where(fn ($w) => $w->where('phone', 'like', "{$q}%")->orWhere('name', 'like', "%{$q}%"))
            ->orderBy('name')->limit(10)->get()
            ->map(fn (Customer $c) => ['id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'due' => number_format((float) $c->due, 2, '.', '')]);

        return response()->json($customers);
    }

    public function createCustomer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'regex:/^01[3-9]\d{8}$/', 'unique:customers,phone'],
            'address' => ['nullable', 'string', 'max:255'],
        ], ['phone.regex' => __('Phone must be a Bangladeshi mobile number like 01712345678.')]);

        $c = Customer::query()->create($data);

        return response()->json(['id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'due' => '0.00'], 201);
    }

    /** @return list<array<string, mixed>> */
    private function heldBills(Request $request): array
    {
        return HeldBill::query()->where('user_id', $request->user()->id)->latest()->get()
            ->map(fn (HeldBill $h) => [
                'id' => $h->id,
                'label' => $h->label,
                'created_at' => $h->created_at?->toISOString(),
                'data' => $h->data,
            ])->all();
    }
}
