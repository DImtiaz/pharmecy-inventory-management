<?php

namespace App\Services\Accounts;

use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CustomerPaymentService
{
    public function __construct(private CustomerAccounts $accounts) {}

    /** @param array{amount: float|string, method: string, paid_on: string, note?: string|null} $data */
    public function receive(Customer $customer, array $data, User $user): CustomerPayment
    {
        return DB::transaction(function () use ($customer, $data, $user) {
            $amount = round((float) $data['amount'], 2);
            $due = $this->accounts->due($customer);

            if ($amount > $due + 0.001) {
                throw new InvalidArgumentException(__('Amount is more than the baki (:due).', ['due' => number_format($due, 2)]));
            }

            $payment = $customer->payments()->create([
                'user_id' => $user->id,
                'amount' => $amount,
                'method' => $data['method'],
                'paid_on' => $data['paid_on'],
                'note' => $data['note'] ?? null,
            ]);

            activity()->performedOn($payment)->causedBy($user)
                ->withProperties(['customer' => $customer->name, 'amount' => $amount])->log('customer.payment');

            return $payment;
        });
    }
}
