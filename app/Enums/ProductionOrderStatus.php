<?php

namespace App\Enums;

/**
 * Where a production order stands. Derived from sent_at and cancelled_at, never stored.
 */
enum ProductionOrderStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Cancelled = 'cancelled';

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
