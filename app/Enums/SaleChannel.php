<?php

namespace App\Enums;

/**
 * How a showroom item was sold: to a shop customer (retail) or in quantity to
 * a wholesale customer.
 */
enum SaleChannel: string
{
    case Retail = 'retail';
    case Wholesale = 'wholesale';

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
