<?php

namespace App\Services\Returns;

use App\Enums\MovementType;
use App\Models\Batch;
use App\Models\Supplier;
use App\Models\SupplierReturn;
use App\Models\User;
use App\Services\NumberGenerator;
use App\Services\Stock\StockLedger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SupplierReturnService
{
    public const REASONS = ['expired', 'damaged', 'wrong_item', 'other'];

    public function __construct(private StockLedger $ledger, private NumberGenerator $numbers) {}

    /**
     * @param  list<array{batch_id: int, quantity: int, reason: string}>  $items  quantity in pieces
     */
    public function create(Supplier $supplier, array $items, ?string $note, User $user, ?string $date = null): SupplierReturn
    {
        $items = array_values(array_filter($items, fn ($i) => (int) $i['quantity'] > 0));

        if ($items === []) {
            throw new InvalidArgumentException(__('Choose at least one batch to return.'));
        }

        return DB::transaction(function () use ($supplier, $items, $note, $user, $date) {
            $return = SupplierReturn::query()->create([
                'return_no' => $this->numbers->next('SR'),
                'supplier_id' => $supplier->id,
                'user_id' => $user->id,
                'return_date' => $date ?? now()->toDateString(),
                'note' => $note,
            ]);

            $total = 0.0;

            foreach ($items as $item) {
                if (! in_array($item['reason'], self::REASONS, true)) {
                    throw new InvalidArgumentException('Unknown return reason.');
                }

                $batch = Batch::query()->findOrFail($item['batch_id']);
                $qty = (int) $item['quantity'];
                $this->ledger->move($batch, MovementType::SupplierReturn, -$qty, $return, $item['reason'], $user->id);

                $lineTotal = round($qty * (float) $batch->purchase_price, 2);
                $return->items()->create([
                    'batch_id' => $batch->id,
                    'medicine_id' => $batch->medicine_id,
                    'quantity' => $qty,
                    'unit_cost' => $batch->purchase_price,
                    'line_total' => $lineTotal,
                    'reason' => $item['reason'],
                ]);
                $total += $lineTotal;
            }

            $return->forceFill(['total_amount' => round($total, 2)])->save();

            activity()->performedOn($return)->causedBy($user)
                ->withProperties(['supplier' => $supplier->name, 'total' => $return->total_amount])->log('supplier_return.created');

            return $return;
        });
    }
}
