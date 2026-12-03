<?php

namespace App\Services\Import;

use App\Enums\MovementType;
use App\Models\Medicine;
use App\Models\MedicineBarcode;
use App\Models\User;
use App\Services\Stock\StockLedger;
use App\Support\Expiry;
use Illuminate\Support\Facades\DB;

/**
 * One-time opening stock import.
 *
 * Columns: medicine (brand name or barcode), strength (optional, to pick the right
 * brand), batch_no, expiry (MM/YY), quantity (pieces), purchase_price (per piece), mrp (per piece).
 */
class OpeningStockImporter
{
    public const COLUMNS = ['medicine', 'strength', 'batch_no', 'expiry', 'quantity', 'purchase_price', 'mrp'];

    public function __construct(private SpreadsheetReader $reader, private StockLedger $ledger) {}

    /**
     * @return array{rows: list<array<string, mixed>>, errors: list<array{row: int, messages: list<string>}>}
     */
    public function preview(string $path, string $extension): array
    {
        $rows = [];
        $errors = [];

        foreach ($this->reader->read($path, $extension) as ['row' => $line, 'data' => $d]) {
            $messages = [];
            $medicine = $this->findMedicine($d['medicine'] ?? '', $d['strength'] ?? '', $messages);
            $expiry = Expiry::parse($d['expiry'] ?? null);
            $qty = $d['quantity'] ?? '';
            $cost = $d['purchase_price'] ?? '';
            $mrp = $d['mrp'] ?? '';

            if (trim($d['batch_no'] ?? '') === '') {
                $messages[] = __('Batch no is required.');
            }

            if ($expiry === null) {
                $messages[] = __('Expiry must be MM/YY.');
            }

            if (! ctype_digit((string) $qty) || (int) $qty <= 0) {
                $messages[] = __('Quantity must be a whole number of pieces above 0.');
            }

            if (! is_numeric($cost) || (float) $cost < 0) {
                $messages[] = __('Purchase price must be a number.');
            }

            if (! is_numeric($mrp) || (float) $mrp < 0) {
                $messages[] = __('MRP must be a number.');
            }

            if ($messages !== []) {
                $errors[] = ['row' => $line, 'messages' => $messages];

                continue;
            }

            $rows[] = [
                'row' => $line,
                'medicine_id' => $medicine->id,
                'medicine' => $medicine->displayName(),
                'batch_no' => strtoupper(trim($d['batch_no'])),
                'expiry_date' => $expiry->toDateString(),
                'expired' => Expiry::isPast($expiry),
                'quantity' => (int) $qty,
                'purchase_price' => round((float) $cost, 2),
                'mrp' => round((float) $mrp, 2),
            ];
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    /**
     * @return array{imported: int, skipped: int}
     */
    public function import(string $path, string $extension, User $user): array
    {
        $preview = $this->preview($path, $extension);

        DB::transaction(function () use ($preview, $user) {
            foreach ($preview['rows'] as $row) {
                $this->ledger->receive(Medicine::query()->findOrFail($row['medicine_id']), [
                    'batch_no' => $row['batch_no'],
                    'expiry_date' => $row['expiry_date'],
                    'purchase_price' => $row['purchase_price'],
                    'mrp' => $row['mrp'],
                ], $row['quantity'], MovementType::Opening, null, __('Opening stock import'), $user->id);
            }

            activity()->causedBy($user)->withProperties(['rows' => count($preview['rows'])])->log('stock.opening_import');
        });

        return ['imported' => count($preview['rows']), 'skipped' => count($preview['errors'])];
    }

    /** @param list<string> $messages */
    private function findMedicine(string $name, string $strength, array &$messages): ?Medicine
    {
        $name = trim($name);

        if ($name === '') {
            $messages[] = __('Medicine is required.');

            return null;
        }

        $byBarcode = MedicineBarcode::query()->where('barcode', $name)->value('medicine_id');

        if ($byBarcode !== null) {
            return Medicine::query()->find($byBarcode);
        }

        $matches = Medicine::query()->whereRaw('LOWER(brand_name) = ?', [strtolower($name)])
            ->when(trim($strength) !== '', fn ($q) => $q->whereRaw('LOWER(strength) = ?', [strtolower(trim($strength))]))
            ->limit(2)->get();

        if ($matches->count() === 1) {
            return $matches->first();
        }

        $messages[] = $matches->isEmpty()
            ? __('Medicine ":name" not found in the catalog.', ['name' => $name])
            : __('":name" matches several medicines; add the strength.', ['name' => $name]);

        return null;
    }
}
