<?php

namespace App\Services\Sms;

use App\Models\SmsLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Outgoing SMS. The default driver only logs (no external gateway), so the
 * system is safe by default; a real Bangladeshi gateway driver can implement this.
 */
interface SmsService
{
    public function send(string $to, string $message, ?Model $related = null, array $meta = []): SmsLog;
}
