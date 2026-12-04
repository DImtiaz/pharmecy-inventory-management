<?php

namespace App\Console\Commands;

use App\Enums\DosageForm;
use App\Enums\MovementType;
use App\Models\Medicine;
use App\Services\Stock\StockLedger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('stock:fill-demo {--force : Run even when DEMO_MODE is off and not local}')]
#[Description('Give every medicine without stock an opening batch with placeholder prices (demo/testing only)')]
class StockFillDemo extends Command
{
    public function handle(StockLedger $ledger): int
    {
        if (! config('pharmacy.demo_mode') && ! app()->environment('local', 'testing') && ! $this->option('force')) {
            $this->error('This adds fake stock and placeholder prices. Only run it on a demo or local install (or pass --force).');

            return self::FAILURE;
        }

        $query = Medicine::query()
            ->where('is_active', true)
            ->whereDoesntHave('batches', fn ($q) => $q->where('qty_on_hand', '>', 0)->where('expiry_date', '>=', now()->toDateString()));

        $bar = $this->output->createProgressBar($query->count());
        $done = 0;

        $query->chunkById(500, function ($medicines) use ($ledger, $bar, &$done) {
            DB::transaction(function () use ($medicines, $ledger, $bar, &$done) {
                foreach ($medicines as $medicine) {
                    [$mrp, $qty] = $this->placeholder($medicine);

                    $ledger->receive($medicine, [
                        'batch_no' => 'DEMO-'.strtoupper(substr(md5((string) $medicine->id), 0, 6)),
                        'expiry_date' => now()->addMonths(random_int(12, 30))->endOfMonth()->toDateString(),
                        'purchase_price' => round($mrp * 0.82, 2),
                        'mrp' => $mrp,
                    ], $qty, MovementType::Opening, null, 'Demo opening stock (placeholder prices)');

                    $bar->advance();
                    $done++;
                }
            });
        });

        $bar->finish();
        $this->newLine();
        $this->info("Stocked {$done} medicines.");

        return self::SUCCESS;
    }

    /**
     * MRP per piece and quantity in pieces. Keeps a known MRP; otherwise a rough placeholder by form.
     *
     * @return array{0: float, 1: int}
     */
    private function placeholder(Medicine $medicine): array
    {
        [$min, $max, $qtyMin, $qtyMax] = match ($medicine->dosage_form) {
            DosageForm::Tablet, DosageForm::Capsule => [1, 20, 100, 600],
            DosageForm::Syrup, DosageForm::Suspension => [40, 150, 10, 40],
            DosageForm::Injection => [20, 400, 10, 50],
            DosageForm::Cream, DosageForm::Ointment => [50, 250, 5, 25],
            DosageForm::Drops => [40, 200, 5, 25],
            DosageForm::Inhaler => [250, 700, 3, 12],
            DosageForm::Suppository => [5, 25, 20, 100],
            default => [10, 200, 10, 50],
        };

        $mrp = (float) $medicine->latest_mrp > 0
            ? (float) $medicine->latest_mrp
            : round(random_int($min * 100, $max * 100) / 100 * 2) / 2;

        return [$mrp, random_int($qtyMin, $qtyMax)];
    }
}
