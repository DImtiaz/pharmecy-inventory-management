<?php

namespace App\Services\Stock;

use App\Exceptions\StockException;
use App\Models\Batch;
use App\Models\Medicine;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * First-Expiry-First-Out batch picking for sales.
 * Must run inside a transaction: the batches it returns are row-locked.
 */
class FefoAllocator
{
    /**
     * @return list<array{batch: Batch, quantity: int}>
     */
    public function allocate(Medicine $medicine, int $pieces, ?int $preferredBatchId = null): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('FEFO allocation must run inside a database transaction.');
        }

        if ($pieces <= 0) {
            return [];
        }

        $batches = Batch::query()
            ->where('medicine_id', $medicine->id)
            ->sellable()
            ->inStock()
            ->orderBy('expiry_date')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($preferredBatchId !== null) {
            $preferred = $batches->firstWhere('id', $preferredBatchId);

            if ($preferred === null) {
                $chosen = Batch::query()->find($preferredBatchId);

                if ($chosen !== null && $chosen->medicine_id === $medicine->id && $chosen->isExpired()) {
                    throw StockException::expired($medicine->brand_name, $chosen->batch_no);
                }

                throw StockException::insufficient($medicine->displayName(), $pieces, 0);
            }

            $batches = $batches->reject(fn (Batch $b) => $b->id === $preferredBatchId)->prepend($preferred)->values();
        }

        $available = (int) $batches->sum('qty_on_hand');

        if ($available < $pieces) {
            throw StockException::insufficient($medicine->displayName(), $pieces, $available);
        }

        $plan = [];
        $remaining = $pieces;

        foreach ($batches as $batch) {
            if ($remaining === 0) {
                break;
            }

            $take = min($remaining, $batch->qty_on_hand);
            $plan[] = ['batch' => $batch, 'quantity' => $take];
            $remaining -= $take;
        }

        return $plan;
    }

    /** Sellable (non-expired) stock for a medicine, in pieces. */
    public function sellableQuantity(Medicine $medicine): int
    {
        return (int) Batch::query()->where('medicine_id', $medicine->id)->sellable()->sum('qty_on_hand');
    }
}
