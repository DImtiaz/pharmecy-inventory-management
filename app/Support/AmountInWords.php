<?php

namespace App\Support;

final class AmountInWords
{
    private const ONES = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten',
        'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];

    private const TENS = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

    /** "Taka One Thousand Two Hundred Fifty and Fifty Paisa Only" (South-Asian grouping: lakh, crore). */
    public static function taka(float|string $amount): string
    {
        $amount = round((float) $amount, 2);
        $taka = (int) floor($amount);
        $paisa = (int) round(($amount - $taka) * 100);

        $words = 'Taka '.($taka === 0 ? 'Zero' : ucwords(self::words($taka)));

        if ($paisa > 0) {
            $words .= ' and '.ucwords(self::words($paisa)).' Paisa';
        }

        return $words.' Only';
    }

    private static function words(int $n): string
    {
        $parts = [];

        foreach ([[10000000, 'crore'], [100000, 'lakh'], [1000, 'thousand'], [100, 'hundred']] as [$size, $name]) {
            if ($n >= $size) {
                $parts[] = self::words(intdiv($n, $size)).' '.$name;
                $n %= $size;
            }
        }

        if ($n > 0) {
            $parts[] = $n < 20 ? self::ONES[$n] : trim(self::TENS[intdiv($n, 10)].' '.self::ONES[$n % 10]);
        }

        return implode(' ', $parts);
    }
}
