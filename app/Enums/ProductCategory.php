<?php

namespace App\Enums;

/**
 * What Zawaya sells and what suppliers provide.
 */
enum ProductCategory: string
{
    case LivingRooms = 'living_rooms';
    case Bedrooms = 'bedrooms';
    case DiningRooms = 'dining_rooms';
    case Kitchens = 'kitchens';
    case Tables = 'tables';
    case Curtains = 'curtains';
    case Other = 'other';

    /**
     * All values as plain strings.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $category): string => $category->value, self::cases());
    }
}
