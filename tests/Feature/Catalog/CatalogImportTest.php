<?php

use App\Models\Manufacturer;
use App\Models\Medicine;
use App\Models\User;
use App\Services\Import\CatalogImporter;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

function csvFile(string $content): string
{
    $path = tempnam(sys_get_temp_dir(), 'cat').'.csv';
    file_put_contents($path, $content);

    return $path;
}

const HEADER = "brand_name,generic_name,strength,dosage_form,manufacturer,category,barcode,units_per_strip,strips_per_box,mrp,reorder_level,rack_location,prescription_required,controlled\n";

it('imports valid rows and reports bad ones', function () {
    $path = csvFile(HEADER
        ."Fevorin,Paracetamol,500 mg,tab,Acme Ltd,Analgesic,111,10,20,1.20,100,A1,no,no\n"
        .",Missing brand,10 mg,tablet,Acme Ltd,,,10,10,1,0,,no,no\n"
        ."Bad Form,Something,1 mg,gummy,Acme Ltd,,,10,10,1,0,,no,no\n"
        ."Coughlin,Dextromethorphan,10 mg/5 ml,syrup,Beta Labs,Cough,222|333,,,85,10,C1,yes,no\n");

    $importer = app(CatalogImporter::class);
    $preview = $importer->preview($path, 'csv');

    expect($preview['rows'])->toHaveCount(2)
        ->and(collect($preview['errors'])->pluck('row')->all())->toBe([3, 4]);

    $result = $importer->import($path, 'csv');

    expect($result)->toBe(['created' => 2, 'updated' => 0, 'skipped' => 2])
        ->and(Medicine::query()->count())->toBe(2)
        ->and(Manufacturer::query()->pluck('name')->sort()->values()->all())->toBe(['Acme Ltd', 'Beta Labs'])
        ->and(Medicine::query()->where('brand_name', 'Coughlin')->first()->barcodes()->count())->toBe(2)
        ->and(Medicine::query()->where('brand_name', 'Coughlin')->first()->prescription_required)->toBeTrue()
        ->and(Medicine::query()->where('brand_name', 'Fevorin')->first()->dosage_form->value)->toBe('tablet');
});

it('updates an existing medicine on re-import instead of duplicating', function () {
    $path = csvFile(HEADER."Fevorin,Paracetamol,500 mg,tablet,Acme,,111,10,20,1.20,100,A1,no,no\n");
    app(CatalogImporter::class)->import($path, 'csv');

    $path = csvFile(HEADER."Fevorin,Paracetamol,500 mg,tablet,Acme,,111,10,20,1.50,100,B2,no,no\n");
    $result = app(CatalogImporter::class)->import($path, 'csv');

    expect($result['updated'])->toBe(1)
        ->and(Medicine::query()->count())->toBe(1)
        ->and(Medicine::query()->first()->rack_location)->toBe('B2');
});

it('reports duplicate rows and barcodes inside the file', function () {
    $path = csvFile(HEADER
        ."A,G,1 mg,tablet,,,555,10,10,1,0,,no,no\n"
        ."A,G,1 mg,tablet,,,556,10,10,1,0,,no,no\n"
        ."B,G,2 mg,tablet,,,555,10,10,1,0,,no,no\n");

    $preview = app(CatalogImporter::class)->preview($path, 'csv');

    expect($preview['rows'])->toHaveCount(1)->and($preview['errors'])->toHaveCount(2);
});

it('imports nothing when something fails midway', function () {
    $path = csvFile(HEADER."A,G,1 mg,tablet,,,,10,10,1,0,,no,no\nB,G,1 mg,tablet,,,,10,10,1,0,,no,no\n");

    Medicine::creating(function (Medicine $m) {
        if ($m->brand_name === 'B') {
            throw new RuntimeException('disk full');
        }
    });

    expect(fn () => app(CatalogImporter::class)->import($path, 'csv'))->toThrow(RuntimeException::class)
        ->and(Medicine::query()->count())->toBe(0);
});

it('runs the preview and commit flow over HTTP for the owner only', function () {
    $owner = User::factory()->owner()->create();
    $file = UploadedFile::fake()->createWithContent('catalog.csv', HEADER."A,G,1 mg,tablet,,,,10,10,1,0,,no,no\n");

    $token = null;
    $this->actingAs($owner)->post('/medicines/import/preview', ['file' => $file])
        ->assertInertia(function (Assert $page) use (&$token) {
            $page->where('preview.valid_count', 1);
            $token = $page->toArray()['props']['preview']['token'];
        });

    $this->actingAs($owner)->post('/medicines/import', ['token' => $token])->assertRedirect('/medicines');
    expect(Medicine::query()->count())->toBe(1);

    $this->actingAs(User::factory()->salesman()->create())
        ->post('/medicines/import/preview', ['file' => $file])->assertForbidden();
});

it('serves the sample CSV template', function () {
    $this->actingAs(User::factory()->owner()->create())
        ->get('/medicines/import/template')->assertOk()->assertDownload('medicine-catalog-template.csv');
});
