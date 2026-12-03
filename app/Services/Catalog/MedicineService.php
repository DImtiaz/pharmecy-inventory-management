<?php

namespace App\Services\Catalog;

use App\Models\Medicine;
use App\Models\MedicineBarcode;
use Illuminate\Support\Facades\DB;

class MedicineService
{
    /**
     * Create or update a medicine and sync its barcodes.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $barcodes
     */
    public function save(array $data, array $barcodes, ?Medicine $medicine = null): Medicine
    {
        return DB::transaction(function () use ($data, $barcodes, $medicine) {
            $isEdit = $medicine !== null;
            $medicine ??= new Medicine;
            $medicine->fill($data);

            // An owner edit protects the row from being overwritten by catalog:import.
            if ($isEdit && $medicine->isDirty()) {
                $medicine->edited_by_user = true;
            }

            $medicine->save();
            $this->syncBarcodes($medicine, $barcodes);

            return $medicine;
        });
    }

    /** @param list<string> $barcodes */
    public function syncBarcodes(Medicine $medicine, array $barcodes): void
    {
        $barcodes = array_values(array_unique(array_filter(array_map('trim', $barcodes))));

        $medicine->barcodes()->whereNotIn('barcode', $barcodes)->delete();

        foreach ($barcodes as $code) {
            MedicineBarcode::query()->firstOrCreate(['barcode' => $code], ['medicine_id' => $medicine->id]);
        }
    }

    /** @return list<string> */
    public static function splitBarcodes(?string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\s,|;]+/', (string) $text) ?: [])));
    }
}
