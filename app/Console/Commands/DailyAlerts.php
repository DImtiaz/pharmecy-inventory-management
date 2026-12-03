<?php

namespace App\Console\Commands;

use App\Services\AlertService;
use App\Services\SettingsService;
use App\Services\Sms\BakiReminderService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('alerts:daily')]
#[Description('Record the daily alert summary and, if enabled in Settings, send baki reminders')]
class DailyAlerts extends Command
{
    public function handle(AlertService $alerts, SettingsService $settings, BakiReminderService $reminders): int
    {
        $summary = $alerts->summary(true);
        activity()->withProperties($summary)->log('alerts.daily');
        $this->table(array_keys($summary), [array_values($summary)]);

        if ($settings->get('baki_reminders_auto')) {
            $sent = 0;
            foreach ($alerts->overdueCustomers() as $customer) {
                try {
                    $reminders->send($customer);
                    $sent++;
                } catch (Throwable $e) {
                    report($e);
                }
            }
            $this->info("Baki reminders logged: {$sent}");
        }

        return self::SUCCESS;
    }
}
