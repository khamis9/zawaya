<?php

namespace App\Enums;

/**
 * Where a showroom display item stands.
 */
enum DisplayStatus: string
{
    case OnDisplay = 'on_display';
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
