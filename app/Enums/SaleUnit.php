<?php

namespace App\Enums;

/**
 * How a model is taken: as the full set, or as chosen pieces with quantities.
 * Showroom display items use it now; preform lines will use the same shape.
 */
enum SaleUnit: string
{
    case Set = 'set';
    case Pieces = 'pieces';

    /**
     * All values as plain strings.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $unit): string => $unit->value, self::cases());
    }
}
