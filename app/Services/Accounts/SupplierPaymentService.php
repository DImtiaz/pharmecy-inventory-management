<?php

namespace App\Services\Accounts;

use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SupplierPaymentService
{
    /** @param array{amount: float|string, method: string, paid_on: string, note?: string|null} $data */
    public function pay(Supplier $supplier, array $data, User $user): SupplierPayment
    {
        return DB::transaction(function () use ($supplier, $data, $user) {
            $payment = $supplier->payments()->create([
                'user_id' => $user->id,
                'amount' => round((float) $data['amount'], 2),
                'method' => $data['method'],
                'paid_on' => $data['paid_on'],
                'note' => $data['note'] ?? null,
            ]);

            activity()->performedOn($payment)->causedBy($user)
                ->withProperties(['supplier' => $supplier->name, 'amount' => $payment->amount])->log('supplier.payment');

            return $payment;
        });
    }
}
