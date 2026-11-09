<?php

namespace App\Enums;

/**
 * The shape of a production order, derived from the line's product category.
 */
enum ProductionOrderType: string
{
    case LivingRoom = 'living_room';
    case Bedroom = 'bedroom';
    case Generic = 'generic';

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
