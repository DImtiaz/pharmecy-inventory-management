<?php

namespace App\Services\Stock;

use App\Enums\PackUnit;
use App\Models\Medicine;
use InvalidArgumentException;

/**
 * Box → strip → piece maths. Quantities are always stored in pieces.
 */
class UnitConverter
{
    public function piecesPer(Medicine $medicine, PackUnit|string $unit): int
    {
        $unit = $unit instanceof PackUnit ? $unit : PackUnit::from($unit);

        return match ($unit) {
            PackUnit::Piece => 1,
            PackUnit::Strip => $medicine->units_per_strip
                ?? throw new InvalidArgumentException("{$medicine->brand_name} is not sold in strips."),
            PackUnit::Box => $medicine->strips_per_box
                ? ($medicine->units_per_strip ?? 1) * $medicine->strips_per_box
                : throw new InvalidArgumentException("{$medicine->brand_name} is not sold in boxes."),
        };
    }

    public function toPieces(Medicine $medicine, PackUnit|string $unit, int $qty): int
    {
        return $this->piecesPer($medicine, $unit) * $qty;
    }

    /**
     * Units this medicine can be bought/sold in, largest first.
     *
     * @return list<array{unit: string, pieces: int}>
     */
    public function availableUnits(Medicine $medicine): array
    {
        $units = [];

        if ($medicine->strips_per_box) {
            $units[] = ['unit' => PackUnit::Box->value, 'pieces' => $this->piecesPer($medicine, PackUnit::Box)];
        }

        if ($medicine->units_per_strip) {
            $units[] = ['unit' => PackUnit::Strip->value, 'pieces' => $medicine->units_per_strip];
        }

        $units[] = ['unit' => PackUnit::Piece->value, 'pieces' => 1];

        return $units;
    }

    /**
     * Split pieces into boxes, strips and loose pieces.
     *
     * @return array{box: int, strip: int, piece: int}
     */
    public function breakdown(Medicine $medicine, int $pieces): array
    {
        $out = ['box' => 0, 'strip' => 0, 'piece' => 0];
        $sign = $pieces < 0 ? -1 : 1;
        $rest = abs($pieces);

        foreach ($this->availableUnits($medicine) as $u) {
            $out[$u['unit']] = intdiv($rest, $u['pieces']) * $sign;
            $rest %= $u['pieces'];
        }

        return $out;
    }

    /** Human text such as "2 box, 3 strip, 4 tablet". */
    public function describe(Medicine $medicine, int $pieces): string
    {
        if ($pieces === 0) {
            return '0';
        }

        $parts = [];

        foreach ($this->breakdown($medicine, $pieces) as $unit => $n) {
            if ($n !== 0) {
                $label = $unit === 'piece' ? $medicine->pieceLabel() : $unit;
                $parts[] = "{$n} {$label}";
            }
        }

        return implode(', ', $parts);
    }
}
