<?php

use App\Enums\MovementType;
use App\Models\Batch;
use App\Models\Medicine;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Import\OpeningStockImporter;

it('imports opening stock with opening movements and reports bad rows', function () {
    $owner = User::factory()->owner()->create();
    Medicine::factory()->create(['brand_name' => 'Fevorin', 'strength' => '500 mg']);
    $syrup = Medicine::factory()->bottle()->create(['brand_name' => 'Coughlin', 'strength' => '100 ml']);
    $syrup->barcodes()->create(['barcode' => '777']);

    $path = tempnam(sys_get_temp_dir(), 'os').'.csv';
    file_put_contents($path, "medicine,strength,batch_no,expiry,quantity,purchase_price,mrp\n"
        .'Fevorin,500 mg,fv1,08/'.now()->addYear()->format('y').",200,0.95,1.20\n"
        .'777,,cl9,11/'.now()->addYear()->format('y').",12,68,85\n"
        ."Unknown,,x,08/30,5,1,1\n"
        ."Fevorin,500 mg,fv2,bad,5,1,1\n"
        ."Fevorin,500 mg,fv3,08/30,-5,1,1\n");

    $importer = app(OpeningStockImporter::class);
    $preview = $importer->preview($path, 'csv');

    expect($preview['rows'])->toHaveCount(2)->and($preview['errors'])->toHaveCount(3);

    $result = $importer->import($path, 'csv', $owner);

    expect($result)->toBe(['imported' => 2, 'skipped' => 3])
        ->and(Batch::query()->where('batch_no', 'FV1')->first()->qty_on_hand)->toBe(200)
        ->and(StockMovement::query()->where('type', MovementType::Opening)->count())->toBe(2);
});
