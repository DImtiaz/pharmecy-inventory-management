<?php

namespace App\Services\Accounts;

use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\SupplierReturn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Supplier running due = opening due + purchases − payments − returns.
 */
class SupplierAccounts
{
    /**
     * Adds a `due` column to a supplier query.
     *
     * @param  Builder<Supplier>  $query
     * @return Builder<Supplier>
     */
    public function withDue(Builder $query): Builder
    {
        $purchases = Purchase::query()->selectRaw('COALESCE(SUM(total), 0)')
            ->whereColumn('purchases.supplier_id', 'suppliers.id')->where('status', 'completed');
        $payments = SupplierPayment::query()->selectRaw('COALESCE(SUM(amount), 0)')
            ->whereColumn('supplier_payments.supplier_id', 'suppliers.id');
        $returns = SupplierReturn::query()->selectRaw('COALESCE(SUM(total_amount), 0)')
            ->whereColumn('supplier_returns.supplier_id', 'suppliers.id');

        return $query->select('suppliers.*')
            ->selectSub($purchases, 'purchases_total')
            ->selectSub($payments, 'payments_total')
            ->selectSub($returns, 'returns_total')
            ->addSelect(DB::raw('(suppliers.opening_due + ('.$purchases->toRawSql().') - ('.$payments->toRawSql().') - ('.$returns->toRawSql().')) as due'));
    }

    public function due(Supplier $supplier): float
    {
        $purchases = (float) $supplier->purchases()->where('status', 'completed')->sum('total');
        $payments = (float) $supplier->payments()->sum('amount');
        $returns = (float) $supplier->returns()->sum('total_amount');

        return round((float) $supplier->opening_due + $purchases - $payments - $returns, 2);
    }

    public function totalDue(): float
    {
        return round((float) $this->withDue(Supplier::query())->get()->sum('due'), 2);
    }
}
