<?php

namespace App\Enums;

enum DosageForm: string
{
    case Tablet = 'tablet';
    case Capsule = 'capsule';
    case Syrup = 'syrup';
    case Suspension = 'suspension';
    case Injection = 'injection';
    case Cream = 'cream';
    case Ointment = 'ointment';
    case Drops = 'drops';
    case Inhaler = 'inhaler';
    case Suppository = 'suppository';
    case Other = 'other';

    /** Name of a single piece for display (e.g. "tablet", "bottle"). */
    public function pieceLabel(): string
    {
        return match ($this) {
            self::Tablet => 'tablet',
            self::Capsule => 'capsule',
            self::Syrup, self::Suspension, self::Drops => 'bottle',
            self::Injection => 'vial',
            self::Cream, self::Ointment => 'tube',
            self::Inhaler => 'inhaler',
            self::Suppository => 'piece',
            self::Other => 'piece',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
