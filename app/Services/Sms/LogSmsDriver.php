<?php

namespace App\Services\Sms;

use App\Models\Shop;
use App\Models\SmsLog;
use Illuminate\Database\Eloquent\Model;

/** Writes the message to `sms_logs` instead of sending it. */
class LogSmsDriver implements SmsService
{
    public function send(string $to, string $message, ?Model $related = null, array $meta = []): SmsLog
    {
        return SmsLog::query()->create([
            'shop_id' => Shop::current()->id,
            'to' => $to,
            'message' => $message,
            'driver' => 'log',
            'status' => 'logged',
            'related_type' => $related?->getMorphClass(),
            'related_id' => $related?->getKey(),
            'meta' => $meta ?: null,
        ]);
    }
}
