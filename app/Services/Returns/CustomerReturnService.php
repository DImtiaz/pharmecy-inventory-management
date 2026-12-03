<?php

namespace App\Services\Returns;

use App\Enums\MovementType;
use App\Models\CustomerReturn;
use App\Models\CustomerReturnItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\Accounts\CustomerAccounts;
use App\Services\NumberGenerator;
use App\Services\Stock\StockLedger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Customer returns: stock goes back to the batch it was sold from; damaged
 * returns are recorded and written off straight away.
 */
class CustomerReturnService
{
    public function __construct(
        private StockLedger $ledger,
        private NumberGenerator $numbers,
        private CustomerAccounts $accounts,
    ) {}

    /**
     * @param  list<array{sale_item_id: int, quantity: int, damaged?: bool}>  $items  quantity in pieces
     */
    public function create(Sale $sale, array $items, string $refundMethod, ?string $note, User $user): CustomerReturn
    {
        if ($sale->isVoided()) {
            throw new InvalidArgumentException(__('A voided sale cannot be returned.'));
        }

        $items = array_values(array_filter($items, fn ($i) => (int) $i['quantity'] > 0));

        if ($items === []) {
            throw new InvalidArgumentException(__('Choose at least one item to return.'));
        }

        if (! in_array($refundMethod, ['cash', 'baki_adjust'], true)) {
            throw new InvalidArgumentException('Unknown refund method.');
        }

        return DB::transaction(function () use ($sale, $items, $refundMethod, $note, $user) {
            $return = CustomerReturn::query()->create([
                'return_no' => $this->numbers->next('CR'),
                'sale_id' => $sale->id,
                'customer_id' => $sale->customer_id,
                'user_id' => $user->id,
                'return_date' => now()->toDateString(),
                'refund_method' => $refundMethod,
                'note' => $note,
            ]);

            $total = 0.0;
            $cost = 0.0;

            foreach ($items as $row) {
                /** @var SaleItem $saleItem */
                $saleItem = SaleItem::query()->with(['batches', 'medicine'])->lockForUpdate()
                    ->where('sale_id', $sale->id)->findOrFail($row['sale_item_id']);
                $qty = (int) $row['quantity'];
                $left = $saleItem->quantity - $saleItem->returned_qty;

                if ($qty > $left) {
                    throw new InvalidArgumentException(__('Only :n of :name can still be returned.', ['n' => $left, 'name' => $saleItem->medicine->brand_name]));
                }

                $alreadyRefunded = (float) CustomerReturnItem::query()->where('sale_item_id', $saleItem->id)->sum('line_total');
                $amount = $qty === $left
                    ? round((float) $saleItem->line_total - $alreadyRefunded, 2)
                    : round((float) $saleItem->line_total / $saleItem->quantity * $qty, 2);

                $damaged = (bool) ($row['damaged'] ?? false);
                $remaining = $qty;

                // Back into the batches it came from, latest-expiry batch first.
                foreach ($saleItem->batches->sortByDesc('id') as $sib) {
                    if ($remaining === 0) {
                        break;
                    }

                    $take = min($remaining, $sib->quantity - $sib->returned_qty);

                    if ($take <= 0) {
                        continue;
                    }

                    $this->ledger->move($sib->batch_id, MovementType::CustomerReturn, $take, $return, null, $user->id);

                    if ($damaged) {
                        $this->ledger->move($sib->batch_id, MovementType::AdjustmentDamage, -$take, $return, __('Damaged customer return'), $user->id);
                    }

                    $sib->increment('returned_qty', $take);
                    $cost += $take * (float) $sib->unit_cost;

                    CustomerReturnItem::query()->create([
                        'customer_return_id' => $return->id,
                        'sale_item_id' => $saleItem->id,
                        'batch_id' => $sib->batch_id,
                        'medicine_id' => $saleItem->medicine_id,
                        'quantity' => $take,
                        'unit_price' => round($amount / $qty, 2),
                        'line_total' => $take === $qty ? $amount : round($amount / $qty * $take, 2),
                        'damaged' => $damaged,
                    ]);

                    $remaining -= $take;
                }

                $saleItem->increment('returned_qty', $qty);
                $total += $amount;
            }

            $total = round($total, 2);

            if ($refundMethod === 'baki_adjust') {
                if ($sale->customer === null) {
                    throw new InvalidArgumentException(__('This sale has no customer; refund in cash.'));
                }

                if ($total > $this->accounts->due($sale->customer) + 0.001) {
                    throw new InvalidArgumentException(__('Refund is more than the customer\'s baki; refund in cash.'));
                }
            }

            // Damaged items are recorded at their cost but do not come back into sellable stock.
            $return->forceFill(['total_amount' => $total, 'cost_total' => round($cost, 2)])->save();

            activity()->performedOn($return)->causedBy($user)
                ->withProperties(['sale' => $sale->invoice_no, 'total' => $total])->log('customer_return.created');

            return $return;
        });
    }
}
