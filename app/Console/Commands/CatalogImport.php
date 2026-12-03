<?php

namespace App\Console\Commands;

use App\Services\Import\MedexCatalogImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Signature('catalog:import {--path=database/data/medex : Folder with medicine.csv, manufacturer.csv and "dosage form.csv"} {--include-herbal : Also import herbal medicines} {--dry-run : Check everything, write nothing (except the report)}')]
#[Description('Import the MedEx 2022 Bangladesh medicine catalog (names, generics, forms, makers, pack sizes; never prices)')]
class CatalogImport extends Command
{
    public function handle(MedexCatalogImporter $importer): int
    {
        $path = (string) $this->option('path');
        $path = str_starts_with($path, '/') ? $path : base_path($path);
        $started = microtime(true);

        try {
            $result = $importer->run(rtrim($path, '/'), (bool) $this->option('include-herbal'), (bool) $this->option('dry-run'));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->warn('Dry run: nothing was saved.');
        }

        $this->table(['Imported', 'Updated', 'Unchanged', 'Kept (edited/hand-added)', 'Skipped', 'of which duplicates', 'New manufacturers', 'New dosage forms'], [[
            $result['imported'], $result['updated'], $result['unchanged'], $result['kept_edited'],
            $result['skipped'], $result['duplicates'], $result['manufacturers'], $result['dosage_forms'],
        ]]);
        $this->info(sprintf('Done in %.1f s. Skipped rows: %s', microtime(true) - $started, $result['report_path']));

        return self::SUCCESS;
    }
}
