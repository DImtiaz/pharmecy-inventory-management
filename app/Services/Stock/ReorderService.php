<?php

namespace App\Services\Stock;

use App\Models\Medicine;
use App\Models\PurchaseItem;
use App\Models\SaleItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Items at or below their reorder level, grouped by the supplier they were last
 * bought from, with a suggested quantity based on the last 30 days of sales.
 */
class ReorderService
{
    public function __construct(private UnitConverter $units) {}

    /**
     * @return Collection<int, array{supplier_id: int|null, supplier: string, items: list<array<string, mixed>>}>
     */
    public function list(): Collection
    {
        $medicines = Medicine::query()->where('is_active', true)->withStock()
            ->whereRaw('(select coalesce(sum(qty_on_hand), 0) from batches where batches.medicine_id = medicines.id) <= medicines.reorder_level')
            ->orderBy('brand_name')->get();

        if ($medicines->isEmpty()) {
            return collect();
        }

        $ids = $medicines->pluck('id');

        $sold = SaleItem::query()->whereIn('medicine_id', $ids)
            ->whereHas('sale', fn ($q) => $q->where('status', 'completed')->where('sold_at', '>=', now()->subDays(30)))
            ->groupBy('medicine_id')->select('medicine_id', DB::raw('SUM(quantity - returned_qty) as qty'))
            ->pluck('qty', 'medicine_id');

        $lastSupplier = PurchaseItem::query()->whereIn('medicine_id', $ids)
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->join('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
            ->where('purchases.status', 'completed')
            ->orderBy('purchase_items.id')
            ->get(['purchase_items.medicine_id', 'suppliers.id as supplier_id', 'suppliers.name as supplier_name'])
            ->keyBy('medicine_id');

        return $medicines->map(function (Medicine $m) use ($sold, $lastSupplier) {
            $stock = (int) $m->stock_qty;
            $sold30 = (int) ($sold[$m->id] ?? 0);
            $need = max(0, $m->reorder_level - $stock) + $sold30;
            $need = max($need, $m->reorder_level > 0 ? $m->reorder_level : 1);
            $packUnit = $this->units->availableUnits($m)[0];
            $packs = (int) ceil($need / $packUnit['pieces']);
            $supplier = $lastSupplier[$m->id] ?? null;

            return [
                'medicine_id' => $m->id,
                'medicine' => $m->displayName(),
                'generic_name' => $m->generic_name,
                'stock_qty' => $stock,
                'stock_text' => $this->units->describe($m, $stock),
                'reorder_level' => $m->reorder_level,
                'sold_30_days' => $sold30,
                'suggested_packs' => $packs,
                'pack_unit' => $packUnit['unit'],
                'suggested_text' => $packs.' '.$packUnit['unit'].($packUnit['pieces'] > 1 ? ' ('.($packs * $packUnit['pieces']).' '.$m->pieceLabel().')' : ''),
                'supplier_id' => $supplier?->supplier_id,
                'supplier' => $supplier?->supplier_name,
            ];
        })->groupBy(fn ($i) => $i['supplier_id'] ?? 0)
            ->map(fn (Collection $items, $sid) => [
                'supplier_id' => $sid ?: null,
                'supplier' => $items->first()['supplier'] ?? __('Never purchased'),
                'items' => $items->values()->all(),
            ])->sortBy('supplier')->values();
    }
}
