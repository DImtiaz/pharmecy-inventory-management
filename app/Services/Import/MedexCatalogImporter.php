<?php

namespace App\Services\Import;

use App\Enums\DosageForm;
use App\Models\Shop;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Spatie\SimpleExcel\SimpleExcelReader;
use Spatie\SimpleExcel\SimpleExcelWriter;

/**
 * One-off import of the MedEx 2022 Bangladesh medicine dataset (medicine.csv,
 * manufacturer.csv, "dosage form.csv").
 *
 * Prices are never read into the database: MRP and purchase price come only
 * from purchase entries. The package column is used only to find the pack size.
 */
class MedexCatalogImporter
{
    public const SOURCE = 'medex_2022';

    private const CHUNK = 500;

    /** Containers that hold one sellable unit (one bottle, one tube, one vial …). */
    private const SINGLE_UNIT_CONTAINERS = [
        'bottle', 'drop', 'tube', 'vial', 'ampoule', 'syringe', 'bag', 'sachet', 'cartridge', 'container',
        'jar', 'pen', 'flexpen', 'solution', 'inhaler', 'spray', 'sprays', 'doses', 'bar', 'pot', 'can',
    ];

    /** @var array{imported: int, updated: int, unchanged: int, kept_edited: int, skipped: int, duplicates: int, manufacturers: int, dosage_forms: int} */
    private array $stats;

    /** @var list<array{line: int, brand: string, strength: string, dosage_form: string, manufacturer: string, reason: string}> */
    private array $report = [];

    /**
     * @return array{imported: int, updated: int, unchanged: int, kept_edited: int, skipped: int, duplicates: int, manufacturers: int, dosage_forms: int, report_path: string}
     */
    public function run(string $path, bool $includeHerbal = false, bool $dryRun = false): array
    {
        $files = [
            'medicine' => $path.'/medicine.csv',
            'manufacturer' => $path.'/manufacturer.csv',
            'dosage' => $path.'/dosage form.csv',
        ];

        foreach ($files as $file) {
            if (! is_file($file)) {
                throw new InvalidArgumentException("Missing file: {$file}");
            }
        }

        $this->stats = ['imported' => 0, 'updated' => 0, 'unchanged' => 0, 'kept_edited' => 0, 'skipped' => 0, 'duplicates' => 0, 'manufacturers' => 0, 'dosage_forms' => 0];
        $this->report = [];
        $shopId = Shop::current()->id;

        DB::connection()->disableQueryLog();
        DB::beginTransaction();

        try {
            $manufacturers = $this->upsertManufacturers($files['manufacturer'], $files['medicine'], $shopId, $includeHerbal);
            $forms = $this->upsertDosageForms($files['dosage'], $files['medicine'], $shopId, $includeHerbal);
            $this->importMedicines($files['medicine'], $shopId, $manufacturers, $forms, $includeHerbal);

            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $reportPath = $path.'/import-report.csv';
        $this->writeReport($reportPath);

        return $this->stats + ['report_path' => $reportPath];
    }

    /** Map a source dosage form name onto our enum. */
    public static function mapDosageForm(string $name): DosageForm
    {
        $n = strtolower($name);

        return match (true) {
            str_contains($n, 'inhal') || str_contains($n, 'nebuli') || str_contains($n, 'respirator') => DosageForm::Inhaler,
            str_contains($n, 'inject') || str_contains($n, 'infusion') => DosageForm::Injection,
            str_contains($n, 'suppositor') || str_contains($n, 'pessary') => DosageForm::Suppository,
            str_contains($n, 'capsule') => DosageForm::Capsule,
            str_contains($n, 'tablet') => DosageForm::Tablet,
            str_contains($n, 'syrup') => DosageForm::Syrup,
            str_contains($n, 'suspension') || str_contains($n, 'emulsion') => DosageForm::Suspension,
            str_contains($n, 'ointment') => DosageForm::Ointment,
            str_contains($n, 'cream') => DosageForm::Cream,
            str_contains($n, 'drop') || str_contains($n, 'ophthalmic') => DosageForm::Drops,
            default => DosageForm::Other,
        };
    }

    /**
     * Pieces per pack from the package text; never a price.
     * "(10's pack: ৳ 50.00)" → 10; "100 ml bottle: ৳ 40" → 1; "Unit Price: ৳ 2" → null.
     */
    public static function piecesPerPack(string $package): ?int
    {
        if (preg_match("/(\d+)\s*'s\s+pack/i", $package, $m)) {
            return (int) $m[1] > 0 ? (int) $m[1] : null;
        }

        $label = strtolower(trim(explode(':', $package)[0]));

        if ($label === '' || str_starts_with($label, 'unit price') || str_starts_with($label, 'price')) {
            return null;
        }

        foreach (self::SINGLE_UNIT_CONTAINERS as $word) {
            if (preg_match('/\b'.preg_quote($word, '/').'\b/', $label)) {
                return 1;
            }
        }

        return null;
    }

    /** @return array<string, int> lower-cased name => id */
    private function upsertManufacturers(string $file, string $medicineFile, int $shopId, bool $includeHerbal): array
    {
        $names = [];
        foreach (SimpleExcelReader::create($file)->getRows() as $row) {
            $names[] = trim((string) ($row['manufacturer name'] ?? ''));
        }
        // Medicines may name a manufacturer the list misses (only rows that will be imported).
        foreach ($this->importableRows($medicineFile, $includeHerbal) as $row) {
            $names[] = trim((string) ($row['manufacturer'] ?? ''));
        }

        return $this->upsertNames('manufacturers', $names, $shopId, fn () => [], 'manufacturers');
    }

    /** @return array<string, int> lower-cased name => id */
    private function upsertDosageForms(string $file, string $medicineFile, int $shopId, bool $includeHerbal): array
    {
        $names = [];
        foreach (SimpleExcelReader::create($file)->getRows() as $row) {
            $names[] = trim((string) ($row['dosage form name'] ?? ''));
        }
        foreach ($this->importableRows($medicineFile, $includeHerbal) as $row) {
            $names[] = trim((string) ($row['dosage form'] ?? ''));
        }

        return $this->upsertNames('dosage_forms', $names, $shopId, fn (string $name) => ['form' => self::mapDosageForm($name)->value], 'dosage_forms');
    }

    /** @return \Generator<int, array<string, mixed>> */
    private function importableRows(string $file, bool $includeHerbal): \Generator
    {
        foreach (SimpleExcelReader::create($file)->getRows() as $row) {
            if ($includeHerbal || strtolower(trim((string) ($row['type'] ?? ''))) !== 'herbal') {
                yield $row;
            }
        }
    }

    /**
     * @param  list<string>  $names
     * @param  callable(string): array<string, mixed>  $extra
     * @return array<string, int>
     */
    private function upsertNames(string $table, array $names, int $shopId, callable $extra, string $statKey): array
    {
        $existing = DB::table($table)->where('shop_id', $shopId)->pluck('id', 'name')
            ->mapWithKeys(fn ($id, $name) => [mb_strtolower($name) => $id])->all();
        $now = now();
        $new = [];

        foreach ($names as $name) {
            $key = mb_strtolower($name);
            if ($name === '' || isset($existing[$key]) || isset($new[$key])) {
                continue;
            }
            $new[$key] = ['shop_id' => $shopId, 'name' => $name, 'created_at' => $now, 'updated_at' => $now] + $extra($name);
        }

        foreach (array_chunk(array_values($new), self::CHUNK) as $chunk) {
            DB::table($table)->insert($chunk);
        }
        $this->stats[$statKey] = count($new);

        return DB::table($table)->where('shop_id', $shopId)->pluck('id', 'name')
            ->mapWithKeys(fn ($id, $name) => [mb_strtolower($name) => $id])->all();
    }

    /**
     * @param  array<string, int>  $manufacturers
     * @param  array<string, int>  $forms
     */
    private function importMedicines(string $file, int $shopId, array $manufacturers, array $forms, bool $includeHerbal): void
    {
        $formEnum = DB::table('dosage_forms')->where('shop_id', $shopId)->pluck('form', 'name')
            ->mapWithKeys(fn ($f, $name) => [mb_strtolower($name) => $f])->all();

        // Every medicine already in the shop, by upsert key.
        $existing = [];
        DB::table('medicines')->where('shop_id', $shopId)
            ->select(['id', 'brand_name', 'strength', 'dosage_form_name', 'dosage_form', 'manufacturer_id', 'generic_name', 'medicine_type', 'pieces_per_pack', 'source', 'edited_by_user', 'deleted_at'])
            ->orderBy('id')->chunk(2000, function ($rows) use (&$existing) {
                foreach ($rows as $r) {
                    $key = $this->key($r->brand_name, $r->strength, $r->dosage_form_name ?? $r->dosage_form, $r->manufacturer_id);
                    $existing[$key] ??= $r;
                }
            });

        $seen = [];
        $inserts = [];
        $now = now();
        $line = 1;

        foreach (SimpleExcelReader::create($file)->getRows() as $row) {
            $line++;
            $brand = trim((string) ($row['brand name'] ?? ''));
            $generic = trim((string) ($row['generic'] ?? ''));
            $strength = trim((string) ($row['strength'] ?? ''));
            $formName = trim((string) ($row['dosage form'] ?? ''));
            $makerName = trim((string) ($row['manufacturer'] ?? ''));
            $type = strtolower(trim((string) ($row['type'] ?? '')));
            $skip = fn (string $reason) => $this->skip($line, $brand, $strength, $formName, $makerName, $reason);

            if ($brand === '' || $generic === '' || $formName === '') {
                $skip('missing brand name, generic or dosage form');

                continue;
            }

            if ($type === 'herbal' && ! $includeHerbal) {
                $skip('herbal (use --include-herbal)');

                continue;
            }

            $makerId = $manufacturers[mb_strtolower($makerName)] ?? null;
            $key = $this->key($brand, $strength, $formName, $makerId);

            if (isset($seen[$key])) {
                $this->stats['duplicates']++;
                $skip("duplicate of line {$seen[$key]}");

                continue;
            }
            $seen[$key] = $line;

            $fields = [
                'generic_name' => mb_substr($generic, 0, 255),
                'dosage_form' => $formEnum[mb_strtolower($formName)] ?? self::mapDosageForm($formName)->value,
                'dosage_form_name' => mb_substr($formName, 0, 100),
                'medicine_type' => in_array($type, ['allopathic', 'herbal'], true) ? $type : null,
                'pieces_per_pack' => self::piecesPerPack((string) ($row['package container'] ?? '').' '.(string) ($row['Package Size'] ?? '')),
            ];

            if (isset($existing[$key])) {
                $this->updateExisting($existing[$key], $fields, $now);

                continue;
            }

            $inserts[] = [
                'shop_id' => $shopId,
                'brand_name' => mb_substr($brand, 0, 255),
                'strength' => $strength === '' ? null : mb_substr($strength, 0, 100),
                'manufacturer_id' => $makerId,
                'source' => self::SOURCE,
                'source_ref' => mb_substr(trim((string) ($row['brand id'] ?? '')), 0, 30) ?: null,
                'edited_by_user' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ] + $fields;

            if (count($inserts) >= self::CHUNK) {
                $this->flush($inserts);
            }
        }

        $this->flush($inserts);
    }

    /** @param list<array<string, mixed>> $inserts */
    private function flush(array &$inserts): void
    {
        if ($inserts === []) {
            return;
        }

        DB::transaction(fn () => DB::table('medicines')->insert($inserts));
        $this->stats['imported'] += count($inserts);
        $inserts = [];
    }

    /** @param array<string, mixed> $fields */
    private function updateExisting(object $current, array $fields, mixed $now): void
    {
        // Added by hand, or edited by the owner: never overwrite.
        if ($current->source !== self::SOURCE || $current->edited_by_user) {
            $this->stats['kept_edited']++;

            return;
        }

        $changed = array_filter($fields, fn ($v, $k) => (string) ($current->{$k} ?? '') !== (string) ($v ?? ''), ARRAY_FILTER_USE_BOTH);

        if ($changed === []) {
            $this->stats['unchanged']++;

            return;
        }

        DB::table('medicines')->where('id', $current->id)->update($changed + ['updated_at' => $now]);
        $this->stats['updated']++;
    }

    private function key(?string $brand, ?string $strength, ?string $form, ?int $makerId): string
    {
        return mb_strtolower(trim((string) $brand)).'|'.mb_strtolower(trim((string) $strength)).'|'.mb_strtolower(trim((string) $form)).'|'.($makerId ?? 0);
    }

    private function skip(int $line, string $brand, string $strength, string $form, string $maker, string $reason): void
    {
        $this->stats['skipped']++;
        $this->report[] = ['line' => $line, 'brand' => $brand, 'strength' => $strength, 'dosage_form' => $form, 'manufacturer' => $maker, 'reason' => $reason];
    }

    private function writeReport(string $path): void
    {
        $writer = SimpleExcelWriter::create($path)->addHeader(['line', 'brand', 'strength', 'dosage_form', 'manufacturer', 'reason']);

        foreach ($this->report as $row) {
            $writer->addRow($row);
        }
        $writer->close();
    }
}
