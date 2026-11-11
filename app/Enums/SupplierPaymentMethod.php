<?php

namespace App\Enums;

/**
 * How a supplier was paid. "Other" comes with a note saying how.
 */
enum SupplierPaymentMethod: string
{
    case Cash = 'cash';
    case Whish = 'whish';
    case Other = 'other';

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
