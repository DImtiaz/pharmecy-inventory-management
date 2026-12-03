<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Medicine;
use App\Models\Sale;
use App\Models\Supplier;
use App\Services\Accounts\CustomerAccounts;
use App\Services\Accounts\SupplierAccounts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Alert counts for dashboard cards and the bell. Supplier dues are owner-only.
 */
class AlertService
{
    public const BAKI_OVERDUE_DAYS = 30;

    public function __construct(
        private SettingsService $settings,
        private SupplierAccounts $suppliers,
        private CustomerAccounts $customers,
    ) {}

    /** @return array{low_stock: int, near_expiry: int, expired: int, supplier_due: int|null, baki_overdue: int} */
    public function summary(bool $owner): array
    {
        return once(fn () => [
            'low_stock' => $this->lowStockQuery()->count(),
            'near_expiry' => $this->nearExpiryQuery()->count(),
            'expired' => Batch::query()->inStock()->expired()->count(),
            'supplier_due' => $owner ? $this->suppliers->withDue(Supplier::query())->get()->where('due', '>', 0)->count() : null,
            'baki_overdue' => $this->overdueCustomers()->count(),
        ]);
    }

    public function count(): int
    {
        $owner = (bool) request()->user()?->isOwner();

        return array_sum(array_map('intval', array_filter($this->summary($owner), fn ($v) => $v !== null)));
    }

    /** @return Builder<Medicine> */
    public function lowStockQuery()
    {
        return Medicine::query()->where('is_active', true)->where('reorder_level', '>', 0)
            ->whereRaw('(select coalesce(sum(qty_on_hand), 0) from batches where batches.medicine_id = medicines.id) <= medicines.reorder_level');
    }

    /** @return Builder<Batch> */
    public function nearExpiryQuery()
    {
        $days = max($this->settings->nearExpiryDays());

        return Batch::query()->inStock()->sellable()
            ->whereDate('expiry_date', '<=', now()->addDays($days)->toDateString());
    }

    /**
     * Customers with baki whose last payment (or, if none, oldest credit sale)
     * is older than BAKI_OVERDUE_DAYS.
     *
     * @return Collection<int, Customer>
     */
    public function overdueCustomers()
    {
        $limit = now()->subDays(self::BAKI_OVERDUE_DAYS);

        return $this->customers->withDue(Customer::query())->get()
            ->filter(fn (Customer $c) => (float) $c->due > 0)
            ->filter(function (Customer $c) use ($limit) {
                $lastPayment = CustomerPayment::query()->where('customer_id', $c->id)->max('paid_on');
                $since = $lastPayment ?? Sale::query()->where('customer_id', $c->id)->where('due_amount', '>', 0)
                    ->where('status', 'completed')->min('sold_at');

                return $since !== null && Carbon::parse($since)->lt($limit);
            })->values();
    }
}
