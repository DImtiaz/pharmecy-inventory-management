<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Expiry dates are month + year; stored as the last day of that month.
 */
final class Expiry
{
    /**
     * Accepts "MM/YY", "MM/YYYY", "YYYY-MM" or a full date. Returns null when unparsable.
     */
    public static function parse(?string $value): ?CarbonImmutable
    {
        $value = trim((string) $value);

        if (preg_match('#^(0?[1-9]|1[0-2])\s*[/\-.]\s*(\d{2}|\d{4})$#', $value, $m)) {
            $year = strlen($m[2]) === 2 ? 2000 + (int) $m[2] : (int) $m[2];

            return CarbonImmutable::create($year, (int) $m[1], 1)->endOfMonth()->startOfDay();
        }

        if (preg_match('#^(\d{4})-(\d{1,2})$#', $value, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            return CarbonImmutable::create((int) $m[1], (int) $m[2], 1)->endOfMonth()->startOfDay();
        }

        if (preg_match('#^\d{4}-\d{2}-\d{2}#', $value)) {
            return CarbonImmutable::parse(substr($value, 0, 10))->endOfMonth()->startOfDay();
        }

        return null;
    }

    public static function isPast(CarbonImmutable $expiry): bool
    {
        return $expiry->lt(CarbonImmutable::today());
    }

    public static function format(CarbonImmutable $date): string
    {
        return $date->format('m/y');
    }
}
