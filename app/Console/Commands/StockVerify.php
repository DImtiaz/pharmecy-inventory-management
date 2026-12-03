<?php

namespace App\Console\Commands;

use App\Services\Stock\StockLedger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('stock:verify')]
#[Description('Recompute every batch quantity from the stock ledger and report mismatches')]
class StockVerify extends Command
{
    public function handle(StockLedger $ledger): int
    {
        $mismatches = $ledger->mismatches();

        if ($mismatches === []) {
            $this->info('Stock OK: every batch quantity matches the ledger.');

            return self::SUCCESS;
        }

        $this->error(count($mismatches).' batch(es) do not match the ledger:');
        $this->table(['Batch ID', 'Medicine', 'Batch no', 'Cached qty', 'Ledger qty'], array_map(
            fn (array $m) => [$m['batch_id'], $m['medicine'], $m['batch_no'], $m['cached'], $m['ledger']],
            $mismatches,
        ));

        return self::FAILURE;
    }
}
