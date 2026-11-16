<?php

namespace App\Enums;

/**
 * Where a piece of ready stock stands: in the warehouse, sold (optionally to a
 * preform) or taken out of stock.
 */
enum StockStatus: string
{
    case InStock = 'in_stock';
    case Sold = 'sold';
    case Removed = 'removed';

    /**
     * All values as plain strings.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $status): string => $status->value, self::cases());
    }
}
