<?php

use App\Enums\MovementType;
use App\Models\Batch;
use App\Models\Medicine;
use App\Models\Sale;
use App\Models\User;
use App\Services\Sales\SaleService;
use App\Services\Stock\FefoAllocator;
use App\Services\Stock\StockLedger;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Two real OS processes try to sell the last unit at the same moment.
 * The batch row lock (FOR UPDATE on MySQL, IMMEDIATE transactions on SQLite)
 * must let exactly one of them succeed.
 *
 * @param  Closure(Medicine): void  $sell  runs inside each child process
 * @return list<string> results from the children
 */
function raceTwoSales(Medicine $medicine, Closure $sell): array
{
    DB::disconnect();

    $files = [];
    $pids = [];

    for ($i = 0; $i < 2; $i++) {
        $files[$i] = sys_get_temp_dir().'/pharmacy-race-'.getmypid()."-{$i}";
        @unlink($files[$i]);

        $pid = pcntl_fork();

        if ($pid === 0) {
            DB::purge();
            $result = 'ok';

            try {
                $sell($medicine);
            } catch (Throwable $e) {
                $result = 'fail:'.class_basename($e).':'.$e->getMessage();
            }

            file_put_contents($files[$i], $result);
            posix_kill(getmypid(), SIGKILL); // skip PHPUnit shutdown handlers in the child
        }

        $pids[] = $pid;
    }

    foreach ($pids as $pid) {
        pcntl_waitpid($pid, $status);
    }

    DB::purge();

    return array_map(fn ($f) => tap((string) @file_get_contents($f), fn () => @unlink($f)), $files);
}

beforeEach(function () {
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('pcntl is required for the concurrency test.');
    }

    $this->dbFile = storage_path('framework/testing/concurrency.sqlite');
    @mkdir(dirname($this->dbFile), 0777, true);
    @unlink($this->dbFile);
    touch($this->dbFile);

    config([
        'database.connections.concurrency' => array_merge(config('database.connections.sqlite'), ['database' => $this->dbFile]),
        'database.default' => 'concurrency',
    ]);

    Artisan::call('migrate:fresh', ['--force' => true]);
});

afterEach(function () {
    DB::disconnect();
    @unlink($this->dbFile);
    @unlink($this->dbFile.'-wal');
    @unlink($this->dbFile.'-shm');
});

it('lets only one of two simultaneous ledger sales take the last unit', function () {
    $medicine = Medicine::factory()->create();
    $batch = stockIn($medicine, 1);

    $results = raceTwoSales($medicine, function (Medicine $m) {
        DB::transaction(function () use ($m) {
            $plan = app(FefoAllocator::class)->allocate($m, 1);
            usleep(300_000); // hold the lock while the other process tries

            foreach ($plan as $line) {
                app(StockLedger::class)->move($line['batch'], MovementType::Sale, -$line['quantity']);
            }
        });
    });

    expect(array_filter($results, fn ($r) => $r === 'ok'))->toHaveCount(1)
        ->and(array_values(array_filter($results, fn ($r) => $r !== 'ok')))->toHaveCount(1)
        ->and(implode('', $results))->toContain('fail:StockException')
        ->and(Batch::query()->find($batch->id)->qty_on_hand)->toBe(0)
        ->and(app(StockLedger::class)->mismatches())->toBe([]);
});

it('lets only one of two simultaneous POS sales take the last strip', function () {
    $medicine = Medicine::factory()->create(['units_per_strip' => 10, 'strips_per_box' => 10]);
    $batch = stockIn($medicine, 10);
    $seller = User::factory()->salesman()->create();

    $results = raceTwoSales($medicine, function (Medicine $m) use ($seller) {
        app(SaleService::class)->create([
            'items' => [['medicine_id' => $m->id, 'unit' => 'strip', 'unit_qty' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 100]],
        ], $seller);
    });

    expect(array_filter($results, fn ($r) => $r === 'ok'))->toHaveCount(1)
        ->and(Sale::query()->count())->toBe(1)
        ->and(Batch::query()->find($batch->id)->qty_on_hand)->toBe(0)
        ->and(app(StockLedger::class)->mismatches())->toBe([]);
});
