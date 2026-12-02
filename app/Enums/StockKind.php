<?php

namespace App\Enums;

/**
 * Whose goods are in the warehouse: the showroom's own stock, or goods that
 * belong to a customer (unpaid, a problem, waiting for pickup).
 */
enum StockKind: string
{
    case ShowroomStock = 'showroom_stock';
    case CustomerGoods = 'customer_goods';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $kind): string => $kind->value, self::cases());
    }
}
