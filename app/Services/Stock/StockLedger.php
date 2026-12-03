<?php

namespace App\Services\Stock;

use App\Enums\MovementType;
use App\Exceptions\StockException;
use App\Models\Batch;
use App\Models\Medicine;
use App\Models\StockMovement;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The only place where stock quantities change.
 *
 * Every change writes one `stock_movements` row and updates the cached
 * `batches.qty_on_hand` in the same transaction, with the batch row locked.
 */
class StockLedger
{
    /**
     * Record a movement on a batch.
     *
     * @param  int  $quantity  signed pieces (+ in, − out)
     */
    public function move(
        Batch|int $batch,
        MovementType $type,
        int $quantity,
        ?Model $reference = null,
        ?string $note = null,
        ?int $userId = null,
    ): StockMovement {
        if ($quantity === 0) {
            throw new InvalidArgumentException('Stock movement quantity cannot be zero.');
        }

        $direction = $type->direction();

        if ($direction !== 0 && ($quantity <=> 0) !== $direction) {
            throw new InvalidArgumentException("Movement {$type->value} must be ".($direction > 0 ? 'positive' : 'negative').'.');
        }

        return DB::transaction(function () use ($batch, $type, $quantity, $reference, $note, $userId) {
            $batchId = $batch instanceof Batch ? $batch->id : $batch;

            /** @var Batch $locked */
            $locked = Batch::query()->with('medicine')->lockForUpdate()->findOrFail($batchId);

            if ($type === MovementType::Sale && $locked->isExpired()) {
                throw StockException::expired($locked->medicine->brand_name, $locked->batch_no);
            }

            $newQty = $locked->qty_on_hand + $quantity;

            if ($newQty < 0) {
                throw StockException::insufficient(
                    $locked->medicine->displayName().' (batch '.$locked->batch_no.')',
                    abs($quantity),
                    $locked->qty_on_hand,
                );
            }

            $movement = StockMovement::query()->create([
                'shop_id' => $locked->shop_id,
                'batch_id' => $locked->id,
                'medicine_id' => $locked->medicine_id,
                'type' => $type,
                'quantity' => $quantity,
                'balance_after' => $newQty,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'user_id' => $userId ?? Auth::id(),
                'note' => $note,
                'created_at' => now(),
            ]);

            // Query-builder update: the only write to qty_on_hand in the app.
            Batch::query()->whereKey($locked->id)->update(['qty_on_hand' => $newQty]);

            if ($batch instanceof Batch) {
                $batch->forceFill(['qty_on_hand' => $newQty])->syncOriginalAttribute('qty_on_hand');
            }

            return $movement;
        });
    }

    /**
     * Stock in: find or create the batch (same medicine + batch no + expiry) and add pieces.
     * Purchase price of an existing batch becomes the weighted average; MRP takes the new value.
     *
     * @param  array{batch_no: string, expiry_date: string|CarbonImmutable, mfg_date?: string|CarbonImmutable|null, purchase_price: float|string, mrp: float|string, supplier_id?: int|null}  $batchData
     */
    public function receive(
        Medicine $medicine,
        array $batchData,
        int $quantity,
        MovementType $type,
        ?Model $reference = null,
        ?string $note = null,
        ?int $userId = null,
    ): Batch {
        if ($quantity <= 0) {
            throw new InvalidArgumentException('Received quantity must be positive.');
        }

        return DB::transaction(function () use ($medicine, $batchData, $quantity, $type, $reference, $note, $userId) {
            $expiry = CarbonImmutable::parse($batchData['expiry_date'])->toDateString();
            $batchNo = trim($batchData['batch_no']);

            $batch = Batch::query()->firstOrCreate(
                ['medicine_id' => $medicine->id, 'batch_no' => $batchNo, 'expiry_date' => $expiry],
                [
                    'shop_id' => $medicine->shop_id,
                    'mfg_date' => $batchData['mfg_date'] ?? null,
                    'purchase_price' => $batchData['purchase_price'],
                    'mrp' => $batchData['mrp'],
                    'supplier_id' => $batchData['supplier_id'] ?? null,
                ],
            );

            /** @var Batch $locked */
            $locked = Batch::query()->lockForUpdate()->findOrFail($batch->id);

            if (! $batch->wasRecentlyCreated) {
                $oldQty = max(0, $locked->qty_on_hand);
                $avg = $oldQty > 0
                    ? round(($oldQty * (float) $locked->purchase_price + $quantity * (float) $batchData['purchase_price']) / ($oldQty + $quantity), 2)
                    : (float) $batchData['purchase_price'];

                $locked->forceFill([
                    'purchase_price' => $avg,
                    'mrp' => $batchData['mrp'],
                    'supplier_id' => $batchData['supplier_id'] ?? $locked->supplier_id,
                    'mfg_date' => $batchData['mfg_date'] ?? $locked->mfg_date,
                ])->save();
            }

            $this->move($locked, $type, $quantity, $reference, $note, $userId);

            $medicine->forceFill(['latest_mrp' => $batchData['mrp']])->save();

            return $locked->refresh();
        });
    }

    /**
     * Sum of the ledger for a batch (the source of truth).
     */
    public function ledgerQuantity(int $batchId): int
    {
        return (int) StockMovement::query()->where('batch_id', $batchId)->sum('quantity');
    }

    /**
     * Batches whose cached qty differs from the ledger sum.
     *
     * @return list<array{batch_id: int, medicine: string, batch_no: string, cached: int, ledger: int}>
     */
    public function mismatches(): array
    {
        $sums = StockMovement::query()
            ->selectRaw('batch_id, SUM(quantity) as total')
            ->groupBy('batch_id')
            ->pluck('total', 'batch_id');

        $out = [];

        Batch::query()->with('medicine:id,brand_name')->orderBy('id')
            ->chunk(500, function ($batches) use ($sums, &$out) {
                foreach ($batches as $batch) {
                    $ledger = (int) ($sums[$batch->id] ?? 0);

                    if ($ledger !== $batch->qty_on_hand) {
                        $out[] = [
                            'batch_id' => $batch->id,
                            'medicine' => (string) $batch->medicine?->brand_name,
                            'batch_no' => $batch->batch_no,
                            'cached' => $batch->qty_on_hand,
                            'ledger' => $ledger,
                        ];
                    }
                }
            });

        return $out;
    }
}
