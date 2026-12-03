<?php

namespace App\Enums;

/**
 * Who makes a preform line: the factory, an outside supplier, or both (part of
 * it from each). The factory only ever gets orders for the first and the last.
 */
enum LineSource: string
{
    case Factory = 'factory';
    case Supplier = 'supplier';
    case Mixed = 'mixed';

    public function makesProductionOrder(): bool
    {
        return $this !== self::Supplier;
    }

    public function ordersFromSupplier(): bool
    {
        return $this !== self::Factory;
    }
}
