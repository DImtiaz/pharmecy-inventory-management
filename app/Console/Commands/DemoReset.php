<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('demo:reset {--force : Run even when DEMO_MODE is off}')]
#[Description('Wipe the database and reseed the GreenLife Pharmacy demo data')]
class DemoReset extends Command
{
    public function handle(): int
    {
        if (! config('pharmacy.demo_mode') && ! $this->option('force')) {
            $this->error('DEMO_MODE is off. This command would erase a real shop\'s data. Use --force only on a demo install.');

            return self::FAILURE;
        }

        Storage::disk('local')->deleteDirectory('invoice-photos');
        Storage::disk('local')->deleteDirectory('logos');

        $this->call('migrate:fresh', ['--force' => true]);
        $this->call('db:seed', ['--class' => 'Database\\Seeders\\DemoSeeder', '--force' => true]);
        $this->call('stock:verify');

        $this->info('Demo data reset.');

        return self::SUCCESS;
    }
}
