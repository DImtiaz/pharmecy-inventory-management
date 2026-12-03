<?php

namespace App\Services\Accounts;

use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\CustomerReturn;
use App\Models\Sale;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Customer baki = credit sales − baki payments − returns adjusted against baki.
 */
class CustomerAccounts
{
    /**
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    public function withDue(Builder $query): Builder
    {
        $sales = Sale::query()->selectRaw('COALESCE(SUM(due_amount), 0)')
            ->whereColumn('sales.customer_id', 'customers.id')->where('status', 'completed');
        $payments = CustomerPayment::query()->selectRaw('COALESCE(SUM(amount), 0)')
            ->whereColumn('customer_payments.customer_id', 'customers.id');
        $returns = CustomerReturn::query()->selectRaw('COALESCE(SUM(total_amount), 0)')
            ->whereColumn('customer_returns.customer_id', 'customers.id')->where('refund_method', 'baki_adjust');

        return $query->select('customers.*')
            ->addSelect(DB::raw('(('.$sales->toRawSql().') - ('.$payments->toRawSql().') - ('.$returns->toRawSql().')) as due'));
    }

    public function due(Customer $customer): float
    {
        $sales = (float) Sale::query()->where('customer_id', $customer->id)->where('status', 'completed')->sum('due_amount');
        $payments = (float) CustomerPayment::query()->where('customer_id', $customer->id)->sum('amount');
        $returns = (float) CustomerReturn::query()->where('customer_id', $customer->id)->where('refund_method', 'baki_adjust')->sum('total_amount');

        return round($sales - $payments - $returns, 2);
    }

    public function totalDue(): float
    {
        return round((float) $this->withDue(Customer::query())->get()->sum('due'), 2);
    }
}
