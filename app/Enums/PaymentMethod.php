<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Bkash = 'bkash';
    case Nagad = 'nagad';
    case Card = 'card';
    case Bank = 'bank';
    case Baki = 'baki';

    /** Methods accepted at the POS. */
    public static function saleMethods(): array
    {
        return ['cash', 'bkash', 'nagad', 'card', 'baki'];
    }

    /** Methods for money paid/received outside the POS. */
    public static function moneyMethods(): array
    {
        return ['cash', 'bkash', 'nagad', 'card', 'bank'];
    }
}
