<?php

namespace App\Enums;

/**
 * Where an after-sales request stands. Open and scheduled are the requests
 * still to be handled (see MaintenanceLog::unfinished()).
 */
enum MaintenanceStatus: string
{
    case Open = 'open';
    case Scheduled = 'scheduled';
    case Done = 'done';
    case Cancelled = 'cancelled';

    /**
     * Requests that still need a visit.
     *
     * @return list<self>
     */
    public static function unfinished(): array
    {
        return [self::Open, self::Scheduled];
    }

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
