<?php

namespace App\Enums;

/**
 * Which side a piece with a side (a corner sofa) is made for.
 */
enum PieceSide: string
{
    case Left = 'left';
    case Right = 'right';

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
