<?php

namespace App\Services\Sms;

use App\Models\Customer;
use App\Models\Shop;
use App\Models\SmsLog;
use App\Services\Accounts\CustomerAccounts;
use InvalidArgumentException;

/**
 * Baki reminder text in Bangla with an English fallback line.
 */
class BakiReminderService
{
    public function __construct(private SmsService $sms, private CustomerAccounts $accounts) {}

    public function message(Customer $customer, float $due): string
    {
        $shop = Shop::current();
        $amount = number_format($due, 2);

        return "প্রিয় {$customer->name}, {$shop->name}-এ আপনার বাকি ৳{$amount}। অনুগ্রহ করে পরিশোধ করুন। "
            ."/ Dear {$customer->name}, your due at {$shop->name} is Tk {$amount}. Please pay at your convenience."
            .($shop->phone ? " {$shop->phone}" : '');
    }

    public function send(Customer $customer, ?int $userId = null): SmsLog
    {
        $due = $this->accounts->due($customer);

        if ($due <= 0) {
            throw new InvalidArgumentException(__('This customer has no baki.'));
        }

        $log = $this->sms->send($customer->phone, $this->message($customer, $due), $customer, ['type' => 'baki_reminder', 'due' => $due, 'user_id' => $userId]);

        activity()->performedOn($customer)->withProperties(['due' => $due])->log('sms.baki_reminder');

        return $log;
    }
}
