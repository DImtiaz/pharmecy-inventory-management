<?php

namespace App\Services\Purchasing;

use App\Models\Batch;
use App\Models\Medicine;
use App\Models\PurchaseItem;
use App\Services\SettingsService;
use App\Services\Stock\UnitConverter;
use App\Support\Expiry;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Yellow, non-blocking sanity checks for purchase entry.
 */
class PurchaseWarnings
{
    public function __construct(private SettingsService $settings, private UnitConverter $units) {}

    /**
     * @param  list<array<string, mixed>>  $items  raw rows: medicine_id, batch_no, expiry, pack_unit, pack_qty, bonus_qty, pack_price, mrp
     * @return array<int, list<string>> warnings keyed by row index
     */
    public function check(array $items): array
    {
        $warnings = [];
        $threshold = (float) $this->settings->get('price_change_warning_percent', 15);
        $expiryMonths = (int) $this->settings->get('purchase_expiry_warning_months', 6);
        $seen = [];

        $medicines = Medicine::query()->whereIn('id', array_filter(array_column($items, 'medicine_id')))->get()->keyBy('id');

        foreach ($items as $i => $item) {
            $w = [];
            $medicine = $medicines[$item['medicine_id'] ?? 0] ?? null;

            if ($medicine === null) {
                continue;
            }

            $batchNo = trim((string) ($item['batch_no'] ?? ''));
            $expiry = Expiry::parse($item['expiry'] ?? null);

            try {
                $pieces = $this->units->piecesPer($medicine, (string) ($item['pack_unit'] ?? 'piece'));
            } catch (InvalidArgumentException) {
                $pieces = 1;
            }

            $packQty = (int) ($item['pack_qty'] ?? 0);
            $bonus = (int) ($item['bonus_qty'] ?? 0);
            $packPrice = (float) ($item['pack_price'] ?? 0);
            $mrpPack = (float) ($item['mrp'] ?? 0);
            $totalPieces = $packQty * $pieces + $bonus;
            $unitCost = $totalPieces > 0 ? ($packPrice * $packQty) / $totalPieces : 0;
            $mrpPiece = $pieces > 0 ? $mrpPack / $pieces : 0;

            if ($packPrice > 0 && $mrpPack > 0 && $packPrice > $mrpPack) {
                $w[] = __('Purchase price is higher than MRP.');
            }

            if ($expiry !== null && ! Expiry::isPast($expiry) && $expiry->lte(CarbonImmutable::today()->addMonths($expiryMonths))) {
                $w[] = __('Expires within :n months (:date).', ['n' => $expiryMonths, 'date' => $expiry->format('m/Y')]);
            }

            $last = PurchaseItem::query()->where('medicine_id', $medicine->id)
                ->whereHas('purchase', fn ($q) => $q->where('status', 'completed'))
                ->latest('id')->first();

            if ($last !== null) {
                if ($this->changedMoreThan((float) $last->mrp, $mrpPiece, $threshold)) {
                    $w[] = __('MRP changed :pct% since last purchase (was :old per piece).', [
                        'pct' => $this->pct((float) $last->mrp, $mrpPiece), 'old' => $last->mrp,
                    ]);
                }

                if ($this->changedMoreThan((float) $last->unit_cost, $unitCost, $threshold)) {
                    $w[] = __('Purchase price changed :pct% since last purchase (was :old per piece).', [
                        'pct' => $this->pct((float) $last->unit_cost, $unitCost), 'old' => $last->unit_cost,
                    ]);
                }
            }

            if ($batchNo !== '' && $expiry !== null) {
                $other = Batch::query()->where('medicine_id', $medicine->id)->where('batch_no', $batchNo)
                    ->whereDate('expiry_date', '!=', $expiry->toDateString())->first();

                if ($other !== null) {
                    $w[] = __('Batch :batch already exists with a different expiry (:date).', [
                        'batch' => $batchNo, 'date' => $other->expiry_date->format('m/Y'),
                    ]);
                }

                $key = $medicine->id.'|'.strtolower($batchNo);

                if (isset($seen[$key])) {
                    $w[] = __('Duplicate of row :row in this invoice.', ['row' => $seen[$key] + 1]);

                    if ($seen[$key.'|expiry'] !== $expiry->toDateString()) {
                        $w[] = __('Same batch number with a different expiry in this invoice.');
                    }
                } else {
                    $seen[$key] = $i;
                    $seen[$key.'|expiry'] = $expiry->toDateString();
                }
            }

            if ($w !== []) {
                $warnings[$i] = $w;
            }
        }

        return $warnings;
    }

    private function changedMoreThan(float $old, float $new, float $percent): bool
    {
        return $old > 0 && $new > 0 && abs($new - $old) / $old * 100 > $percent;
    }

    private function pct(float $old, float $new): string
    {
        return number_format(($new - $old) / $old * 100, 0);
    }
}
