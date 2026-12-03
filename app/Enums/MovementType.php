<?php

namespace App\Enums;

enum MovementType: string
{
    case Opening = 'opening';
    case Purchase = 'purchase';
    case Sale = 'sale';
    case CustomerReturn = 'customer_return';
    case SupplierReturn = 'supplier_return';
    case AdjustmentDamage = 'adjustment_damage';
    case AdjustmentLost = 'adjustment_lost';
    case AdjustmentCount = 'adjustment_count';
    case ExpiredWriteoff = 'expired_writeoff';
    /** Reversal of a purchase or sale when it is voided/edited by the owner. */
    case PurchaseVoid = 'purchase_void';
    case SaleVoid = 'sale_void';

    /** Sign the quantity must have: 1 = in only, -1 = out only, 0 = either. */
    public function direction(): int
    {
        return match ($this) {
            self::Opening, self::Purchase, self::CustomerReturn, self::SaleVoid => 1,
            self::Sale, self::SupplierReturn, self::AdjustmentDamage, self::AdjustmentLost,
            self::ExpiredWriteoff, self::PurchaseVoid => -1,
            self::AdjustmentCount => 0,
        };
    }

    public function label(): string
    {
        return ucwords(str_replace('_', ' ', $this->value));
    }
}
