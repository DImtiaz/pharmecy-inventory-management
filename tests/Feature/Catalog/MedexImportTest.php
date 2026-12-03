<?php

use App\Enums\DosageForm;
use App\Models\Batch;
use App\Models\Manufacturer;
use App\Models\Medicine;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Import\MedexCatalogImporter;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/medex-'.uniqid();
    mkdir($this->dir);
    foreach (['medicine.csv', 'manufacturer.csv', 'dosage form.csv'] as $f) {
        copy(base_path("tests/Fixtures/medex/{$f}"), "{$this->dir}/{$f}");
    }
});

afterEach(fn () => array_map('unlink', glob($this->dir.'/*')) && rmdir($this->dir));

function medexImport(string $dir, array $options = []): void
{
    test()->artisan('catalog:import', ['--path' => $dir] + $options)->assertSuccessful();
}

it('maps fields, forms and manufacturers', function () {
    medexImport($this->dir);

    $tab = Medicine::query()->where('brand_name', 'Fixol')->where('dosage_form', 'tablet')->sole();
    expect($tab->generic_name)->toBe('Paracetamol')
        ->and($tab->strength)->toBe('500 mg')
        ->and($tab->dosage_form)->toBe(DosageForm::Tablet)
        ->and($tab->dosage_form_name)->toBe('Tablet')
        ->and($tab->medicine_type)->toBe('allopathic')
        ->and($tab->manufacturer->name)->toBe('Alpha Labs Ltd.')
        ->and($tab->source)->toBe('medex_2022')
        ->and($tab->edited_by_user)->toBeFalse();

    $inj = Medicine::query()->where('brand_name', 'Ceftrix')->sole();
    expect($inj->dosage_form)->toBe(DosageForm::Injection)->and($inj->dosage_form_name)->toBe('IM/IV Injection');
    expect(Manufacturer::query()->pluck('name')->sort()->values()->all())->toBe(['Alpha Labs Ltd.', 'Beta Pharma']);
    expect(DB::table('dosage_forms')->where('name', 'IM/IV Injection')->value('form'))->toBe('injection');
});

it('extracts pack size only', function () {
    medexImport($this->dir);

    expect(Medicine::query()->where('brand_name', 'Fixol')->where('dosage_form', 'tablet')->value('pieces_per_pack'))->toBe(10)
        ->and(Medicine::query()->where('brand_name', 'Fixol')->where('dosage_form', 'syrup')->value('pieces_per_pack'))->toBe(1)
        ->and(Medicine::query()->where('brand_name', 'Ceftrix')->value('pieces_per_pack'))->toBe(5)
        ->and(Medicine::query()->where('brand_name', 'Dermix')->value('pieces_per_pack'))->toBeNull();

    expect(MedexCatalogImporter::piecesPerPack("Unit Price: ৳ 1.20,(510's pack: ৳ 612.00),"))->toBe(510)
        ->and(MedexCatalogImporter::piecesPerPack('15 gm tube: ৳ 80.00'))->toBe(1)
        ->and(MedexCatalogImporter::piecesPerPack('Price Unavailable'))->toBeNull()
        ->and(MedexCatalogImporter::piecesPerPack(''))->toBeNull();
});

it('saves no price anywhere', function () {
    medexImport($this->dir);

    expect(Medicine::query()->where('latest_mrp', '!=', 0)->count())->toBe(0)
        ->and(Batch::query()->count())->toBe(0)
        ->and(StockMovement::query()->count())->toBe(0);

    $dump = json_encode(DB::table('medicines')->get()).json_encode(DB::table('dosage_forms')->get()).json_encode(DB::table('manufacturers')->get());
    foreach (['৳', '612.37', '35.55', '77.77', '950'] as $price) {
        expect(str_contains($dump, $price))->toBeFalse("found {$price}");
    }
});

it('imports rows without strength', function () {
    medexImport($this->dir);

    expect(Medicine::query()->where('brand_name', 'Dermix')->sole()->strength)->toBeNull();
});

it('keeps the first of duplicate rows and reports the rest', function () {
    medexImport($this->dir);

    $tab = Medicine::query()->where('brand_name', 'Fixol')->where('dosage_form', 'tablet')->sole();
    expect($tab->source_ref)->toBe('1')->and($tab->pieces_per_pack)->toBe(10);

    $report = file_get_contents($this->dir.'/import-report.csv');
    expect($report)->toContain('duplicate of line 2')
        ->toContain('missing brand name')
        ->toContain('herbal');
});

it('skips herbal unless asked', function () {
    medexImport($this->dir);
    expect(Medicine::query()->where('brand_name', 'Tulsi Plus')->exists())->toBeFalse();

    medexImport($this->dir, ['--include-herbal' => true]);
    $herbal = Medicine::query()->where('brand_name', 'Tulsi Plus')->sole();
    expect($herbal->medicine_type)->toBe('herbal')->and($herbal->strength)->toBeNull();
});

it('is idempotent and never overwrites owner edits', function () {
    medexImport($this->dir);
    expect(Medicine::query()->count())->toBe(4);

    // Owner edits one medicine in the app.
    $owner = User::factory()->owner()->create();
    $tab = Medicine::query()->where('brand_name', 'Fixol')->where('dosage_form', 'tablet')->sole();
    $this->actingAs($owner)->put("/medicines/{$tab->id}", [
        'brand_name' => 'Fixol', 'generic_name' => 'Paracetamol BP', 'strength' => '500 mg', 'dosage_form' => 'tablet',
        'manufacturer_id' => $tab->manufacturer_id, 'latest_mrp' => 0, 'reorder_level' => 50, 'units_per_strip' => 10, 'strips_per_box' => 10,
        'prescription_required' => false, 'controlled' => false, 'is_active' => true, 'barcodes' => '',
    ])->assertSessionHasNoErrors();
    expect($tab->fresh()->edited_by_user)->toBeTrue();

    // A changed source row updates unedited medicines only.
    file_put_contents($this->dir.'/medicine.csv', str_replace(['Ceftriaxone', ',Paracetamol,500 mg'], ['Ceftriaxone Sodium', ',Paracetamol Changed,500 mg'], file_get_contents($this->dir.'/medicine.csv')));
    medexImport($this->dir);

    expect(Medicine::query()->count())->toBe(4)
        ->and($tab->fresh()->generic_name)->toBe('Paracetamol BP')
        ->and(Medicine::query()->where('brand_name', 'Ceftrix')->value('generic_name'))->toBe('Ceftriaxone Sodium');

    medexImport($this->dir);
    expect(Medicine::query()->count())->toBe(4);
});

it('writes nothing on a dry run', function () {
    medexImport($this->dir, ['--dry-run' => true]);

    expect(Medicine::query()->count())->toBe(0)->and(Manufacturer::query()->count())->toBe(0)
        ->and(is_file($this->dir.'/import-report.csv'))->toBeTrue();
});

it('fails clearly when files are missing', function () {
    $this->artisan('catalog:import', ['--path' => $this->dir.'/nope'])->assertFailed();
});
