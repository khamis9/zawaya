<?php

namespace App\Enums;

/**
 * How a preform's single discount is expressed.
 */
enum DiscountType: string
{
    case Amount = 'amount';
    case Percent = 'percent';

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
