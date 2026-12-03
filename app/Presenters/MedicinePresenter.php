<?php

namespace App\Presenters;

use App\Models\Batch;
use App\Models\Medicine;
use App\Services\Stock\UnitConverter;

/**
 * Turns medicines/batches into Inertia props. Purchase prices are only
 * included when $withCost is true (owner).
 */
class MedicinePresenter
{
    public function __construct(private UnitConverter $units) {}

    /** @return array<string, mixed> */
    public function row(Medicine $m): array
    {
        $stock = (int) ($m->stock_qty ?? 0);

        return [
            'id' => $m->id,
            'brand_name' => $m->brand_name,
            'generic_name' => $m->generic_name,
            'strength' => $m->strength,
            'dosage_form' => $m->dosage_form->value,
            'manufacturer' => $m->manufacturer?->name,
            'category' => $m->category?->name,
            'rack_location' => $m->rack_location,
            'reorder_level' => $m->reorder_level,
            'latest_mrp' => $m->latest_mrp,
            'stock_qty' => $stock,
            'stock_text' => $this->units->describe($m, $stock),
            'prescription_required' => $m->prescription_required,
            'controlled' => $m->controlled,
            'is_active' => $m->is_active,
            'is_low' => $stock <= $m->reorder_level,
        ];
    }

    /** @return array<string, mixed> */
    public function searchResult(Medicine $m, bool $barcodeMatch = false): array
    {
        $stock = (int) ($m->stock_qty ?? 0);

        return [
            'id' => $m->id,
            'brand_name' => $m->brand_name,
            'generic_name' => $m->generic_name,
            'strength' => $m->strength,
            'dosage_form' => $m->dosage_form->value,
            'piece_label' => $m->pieceLabel(),
            'manufacturer' => $m->manufacturer?->name,
            'rack_location' => $m->rack_location,
            'latest_mrp' => $m->latest_mrp,
            'stock_qty' => $stock,
            'stock_text' => $this->units->describe($m, $stock),
            'prescription_required' => $m->prescription_required,
            'controlled' => $m->controlled,
            'units' => $this->units->availableUnits($m),
            'barcode_match' => $barcodeMatch,
        ];
    }

    /** @return array<string, mixed> */
    public function batch(Batch $b, Medicine $m, bool $withCost): array
    {
        $row = [
            'id' => $b->id,
            'batch_no' => $b->batch_no,
            'expiry_date' => $b->expiry_date->toDateString(),
            'mfg_date' => $b->mfg_date?->toDateString(),
            'mrp' => $b->mrp,
            'qty_on_hand' => $b->qty_on_hand,
            'stock_text' => $this->units->describe($m, $b->qty_on_hand),
            'days_to_expiry' => $b->daysToExpiry(),
            'is_expired' => $b->isExpired(),
        ];

        if ($withCost) {
            $row['purchase_price'] = $b->purchase_price;
            $row['supplier'] = $b->supplier?->name;
        }

        return $row;
    }
}
