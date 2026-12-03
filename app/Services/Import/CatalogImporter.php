<?php

namespace App\Services\Import;

use App\Enums\DosageForm;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\Medicine;
use App\Models\MedicineBarcode;
use App\Services\Catalog\MedicineService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Medicine master list import (CSV/XLSX).
 *
 * Columns: brand_name, generic_name, strength, dosage_form, manufacturer, category,
 * barcode (several separated by |), units_per_strip, strips_per_box, mrp,
 * reorder_level, rack_location, prescription_required, controlled.
 *
 * Valid rows are imported in one transaction; invalid rows are reported and skipped.
 * An existing medicine (same barcode, or same brand + strength + form) is updated.
 */
class CatalogImporter
{
    public const COLUMNS = [
        'brand_name', 'generic_name', 'strength', 'dosage_form', 'manufacturer', 'category', 'barcode',
        'units_per_strip', 'strips_per_box', 'mrp', 'reorder_level', 'rack_location',
        'prescription_required', 'controlled',
    ];

    public function __construct(private SpreadsheetReader $reader, private MedicineService $medicines) {}

    /**
     * @return array{rows: list<array{row: int, data: array<string, mixed>, action: string}>, errors: list<array{row: int, messages: list<string>}>}
     */
    public function preview(string $path, string $extension): array
    {
        $rows = [];
        $errors = [];
        $seenBarcodes = [];
        $seenKeys = [];

        foreach ($this->reader->read($path, $extension) as ['row' => $line, 'data' => $raw]) {
            $data = $this->normalise($raw);
            $v = Validator::make($data, [
                'brand_name' => ['required', 'string', 'max:255'],
                'generic_name' => ['required', 'string', 'max:255'],
                'strength' => ['nullable', 'string', 'max:100'],
                'dosage_form' => ['required', Rule::in(DosageForm::values())],
                'manufacturer' => ['nullable', 'string', 'max:255'],
                'category' => ['nullable', 'string', 'max:255'],
                'units_per_strip' => ['nullable', 'integer', 'min:1', 'max:1000'],
                'strips_per_box' => ['nullable', 'integer', 'min:1', 'max:1000'],
                'mrp' => ['nullable', 'numeric', 'min:0'],
                'reorder_level' => ['nullable', 'integer', 'min:0'],
                'rack_location' => ['nullable', 'string', 'max:50'],
            ]);

            $messages = $v->errors()->all();

            $key = strtolower($data['brand_name'].'|'.$data['strength'].'|'.$data['dosage_form']);
            if (isset($seenKeys[$key])) {
                $messages[] = __('Duplicate of row :row in this file.', ['row' => $seenKeys[$key]]);
            }
            $seenKeys[$key] = $line;

            $existing = $this->findExisting($data);

            foreach ($data['barcodes'] as $code) {
                if (isset($seenBarcodes[$code])) {
                    $messages[] = __('Barcode :code repeats row :row.', ['code' => $code, 'row' => $seenBarcodes[$code]]);
                }
                $seenBarcodes[$code] = $line;

                $ownerId = MedicineBarcode::query()->where('barcode', $code)->value('medicine_id');
                if ($ownerId !== null && $ownerId !== $existing?->id) {
                    $messages[] = __('Barcode :code already belongs to another medicine.', ['code' => $code]);
                }
            }

            if ($messages !== []) {
                $errors[] = ['row' => $line, 'messages' => array_values(array_unique($messages))];

                continue;
            }

            $rows[] = ['row' => $line, 'data' => $data, 'action' => $existing ? 'update' : 'create'];
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    /**
     * Import the valid rows. All or nothing.
     *
     * @return array{created: int, updated: int, skipped: int}
     */
    public function import(string $path, string $extension): array
    {
        $preview = $this->preview($path, $extension);
        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($preview, &$created, &$updated) {
            $manufacturers = [];
            $categories = [];

            foreach ($preview['rows'] as ['data' => $d]) {
                $manufacturerId = $d['manufacturer'] !== null
                    ? ($manufacturers[strtolower($d['manufacturer'])] ??= Manufacturer::query()->firstOrCreate(['name' => $d['manufacturer']])->id)
                    : null;
                $categoryId = $d['category'] !== null
                    ? ($categories[strtolower($d['category'])] ??= Category::query()->firstOrCreate(['name' => $d['category']])->id)
                    : null;

                $existing = $this->findExisting($d);

                $attributes = [
                    'brand_name' => $d['brand_name'],
                    'generic_name' => $d['generic_name'],
                    'strength' => $d['strength'],
                    'dosage_form' => $d['dosage_form'],
                    'manufacturer_id' => $manufacturerId,
                    'category_id' => $categoryId,
                    'units_per_strip' => $d['units_per_strip'],
                    'strips_per_box' => $d['strips_per_box'],
                    'rack_location' => $d['rack_location'],
                    'prescription_required' => $d['prescription_required'],
                    'controlled' => $d['controlled'],
                ];

                if ($d['mrp'] !== null) {
                    $attributes['latest_mrp'] = $d['mrp'];
                }

                if ($d['reorder_level'] !== null) {
                    $attributes['reorder_level'] = $d['reorder_level'];
                }

                $medicine = $this->medicines->save($attributes, [], $existing);

                foreach ($d['barcodes'] as $code) {
                    MedicineBarcode::query()->firstOrCreate(['barcode' => $code], ['medicine_id' => $medicine->id]);
                }

                $existing ? $updated++ : $created++;
            }
        });

        return ['created' => $created, 'updated' => $updated, 'skipped' => count($preview['errors'])];
    }

    /**
     * @param  array<string, string>  $raw
     * @return array<string, mixed>
     */
    private function normalise(array $raw): array
    {
        $get = fn (string $k) => ($raw[$k] ?? '') === '' ? null : $raw[$k];
        $form = strtolower((string) $get('dosage_form'));
        $form = match ($form) {
            'tab', 'tablets' => 'tablet',
            'cap', 'capsules' => 'capsule',
            'syp' => 'syrup',
            'susp' => 'suspension',
            'inj' => 'injection',
            'oint' => 'ointment',
            'drop' => 'drops',
            'supp' => 'suppository',
            default => $form,
        };

        return [
            'brand_name' => $get('brand_name'),
            'generic_name' => $get('generic_name'),
            'strength' => $get('strength'),
            'dosage_form' => $form ?: null,
            'manufacturer' => $get('manufacturer'),
            'category' => $get('category'),
            'barcodes' => MedicineService::splitBarcodes($get('barcode')),
            'units_per_strip' => $get('units_per_strip'),
            'strips_per_box' => $get('strips_per_box'),
            'mrp' => $get('mrp'),
            'reorder_level' => $get('reorder_level'),
            'rack_location' => $get('rack_location'),
            'prescription_required' => SpreadsheetReader::bool($get('prescription_required')),
            'controlled' => SpreadsheetReader::bool($get('controlled')),
        ];
    }

    /** @param array<string, mixed> $d */
    private function findExisting(array $d): ?Medicine
    {
        foreach ($d['barcodes'] as $code) {
            $id = MedicineBarcode::query()->where('barcode', $code)->value('medicine_id');

            if ($id !== null) {
                return Medicine::query()->find($id);
            }
        }

        if ($d['brand_name'] === null) {
            return null;
        }

        return Medicine::query()
            ->where('brand_name', $d['brand_name'])
            ->where('dosage_form', $d['dosage_form'])
            ->where(fn ($q) => $d['strength'] === null ? $q->whereNull('strength') : $q->where('strength', $d['strength']))
            ->first();
    }
}
