<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A business rule about stock was broken (not enough stock, expired batch, ...).
 * The message is safe to show to the user.
 */
class StockException extends RuntimeException
{
    public static function insufficient(string $name, int $requested, int $available): self
    {
        return new self(__('Not enough stock for :name: requested :req, available :avail.', [
            'name' => $name, 'req' => $requested, 'avail' => $available,
        ]));
    }

    public static function expired(string $name, string $batchNo): self
    {
        return new self(__('Batch :batch of :name is expired and cannot be sold.', ['batch' => $batchNo, 'name' => $name]));
    }
}
