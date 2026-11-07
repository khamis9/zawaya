<?php

namespace App\Enums;

/**
 * The size of a living-room piece. Production orders count quantities per size.
 */
enum LivingRoomSize: string
{
    case Large = 'large';
    case Medium = 'medium';
    case Small = 'small';
    case Pouf = 'pouf';
    case ChaiseLongue = 'chaise_longue';

    /**
     * All values as plain strings, in the order pieces are usually listed.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $size): string => $size->value, self::cases());
    }
}
