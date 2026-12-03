<?php

namespace App\Services\Stock;

use App\Enums\MovementType;
use App\Models\Batch;
use App\Models\StockAdjustment;
use App\Models\User;
use App\Services\NumberGenerator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Owner stock adjustments: damage, lost, count correction, expired write-off.
 */
class AdjustmentService
{
    public const TYPES = [
        'damage' => MovementType::AdjustmentDamage,
        'lost' => MovementType::AdjustmentLost,
        'count' => MovementType::AdjustmentCount,
        'expired_writeoff' => MovementType::ExpiredWriteoff,
    ];

    public function __construct(private StockLedger $ledger, private NumberGenerator $numbers) {}

    /**
     * @param  list<array{batch_id: int, quantity_change?: int, counted_qty?: int|null}>  $items
     *                                                                                            quantity_change is signed pieces; for type "count" pass counted_qty instead.
     */
    public function create(string $type, string $reason, array $items, User $user, ?string $scope = null): StockAdjustment
    {
        $movementType = self::TYPES[$type] ?? throw new InvalidArgumentException('Unknown adjustment type.');

        if (trim($reason) === '') {
            throw new InvalidArgumentException(__('A reason is required.'));
        }

        return DB::transaction(function () use ($type, $reason, $items, $user, $scope, $movementType) {
            $adjustment = StockAdjustment::query()->create([
                'adjustment_no' => $this->numbers->next('ADJ'),
                'user_id' => $user->id,
                'type' => $type,
                'reason' => $reason,
                'scope' => $scope,
                'adjusted_at' => now(),
            ]);

            $count = 0;

            foreach ($items as $item) {
                $batch = Batch::query()->lockForUpdate()->findOrFail($item['batch_id']);
                $system = $batch->qty_on_hand;

                if ($type === 'count') {
                    $counted = (int) ($item['counted_qty'] ?? $system);

                    if ($counted < 0) {
                        throw new InvalidArgumentException(__('Counted quantity cannot be negative.'));
                    }

                    $change = $counted - $system;
                } else {
                    $change = -abs((int) ($item['quantity_change'] ?? 0));
                    $counted = null;
                }

                if ($change === 0) {
                    continue;
                }

                if ($type === 'expired_writeoff' && ! $batch->isExpired()) {
                    throw new InvalidArgumentException(__('Batch :b is not expired.', ['b' => $batch->batch_no]));
                }

                $this->ledger->move($batch, $movementType, $change, $adjustment, $reason, $user->id);

                $adjustment->items()->create([
                    'batch_id' => $batch->id,
                    'medicine_id' => $batch->medicine_id,
                    'system_qty' => $system,
                    'counted_qty' => $counted,
                    'quantity_change' => $change,
                    'unit_cost' => $batch->purchase_price,
                ]);
                $count++;
            }

            if ($count === 0) {
                throw new InvalidArgumentException(__('Nothing to adjust: no quantity changed.'));
            }

            activity()->performedOn($adjustment)->causedBy($user)
                ->withProperties(['type' => $type, 'items' => $count, 'reason' => $reason])->log('stock.adjusted');

            return $adjustment;
        });
    }
}
