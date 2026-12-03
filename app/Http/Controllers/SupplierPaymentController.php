<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Services\Accounts\SupplierPaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupplierPaymentController extends Controller
{
    public function store(Request $request, Supplier $supplier, SupplierPaymentService $service): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'method' => ['required', Rule::in(['cash', 'bkash', 'nagad', 'card', 'bank'])],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $service->pay($supplier, $data, $request->user());
        $this->toast(__('Payment recorded.'));

        return back();
    }
}
