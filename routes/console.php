<?php

use Illuminate\Support\Facades\Schedule;

// Morning alert summary (+ optional baki reminders through the SMS log driver).
Schedule::command('alerts:daily')->dailyAt('08:00');

// Daily database backup with spatie/laravel-backup; owner downloads from /backups.
Schedule::command('backup:clean')->dailyAt('01:30');
Schedule::command('backup:run --only-db')->dailyAt('02:00');

// Nightly ledger check: reports (does not fix) any batch whose cached qty drifted.
Schedule::command('stock:verify')->dailyAt('03:00');

// Live demo only: wipe and reseed every night.
Schedule::command('demo:reset')->dailyAt('04:00')->when(fn () => (bool) config('pharmacy.demo_mode'));
