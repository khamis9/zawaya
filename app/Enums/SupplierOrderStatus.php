<?php

namespace App\Enums;

/**
 * Where an order placed with a supplier stands. Stored; changes are logged by hand.
 * Received never changes what we owe: only cancelling does (see SupplierBalances).
 */
enum SupplierOrderStatus: string
{
    case Ordered = 'ordered';
    case Received = 'received';
    case Cancelled = 'cancelled';

    /**
     * All values as plain strings.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
