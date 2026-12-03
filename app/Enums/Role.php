<?php

namespace App\Enums;

enum Role: string
{
    case Owner = 'owner';
    case Salesman = 'salesman';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Salesman => 'Salesman',
        };
    }
}
