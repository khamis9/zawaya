<?php

namespace App\Enums;

/**
 * How a customer paid.
 */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Whish = 'whish';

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
