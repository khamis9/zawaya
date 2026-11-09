<?php

namespace App\Enums;

/**
 * Where a preform stands. Cancelled is only reached through CancelPreform and
 * only left through RestoreCancelledPreform (admin).
 */
enum PreformStatus: string
{
    case Active = 'active';
    case Pending = 'pending';
    case Archived = 'archived';
    case Cancelled = 'cancelled';

    /**
     * All values as plain strings.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $status): string => $status->value, self::cases());
    }

    /**
     * Active and pending preforms can be edited; archived and cancelled ones are read-only.
     */
    public function isEditable(): bool
    {
        return $this === self::Active || $this === self::Pending;
    }

    /**
     * Whether the ordinary status action may move a preform to this status.
     */
    public function canMoveTo(self $target): bool
    {
        return match ($this) {
            self::Active => in_array($target, [self::Pending, self::Archived], true),
            self::Pending => in_array($target, [self::Active, self::Archived], true),
            self::Archived => $target === self::Active,
            self::Cancelled => false,
        };
    }
}
