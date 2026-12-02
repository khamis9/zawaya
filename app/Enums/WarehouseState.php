<?php

namespace App\Enums;

/**
 * Where the goods of one order (a production order or a supplier order linked
 * to a preform) are: still to come, in the warehouse, handed to the customer
 * from the warehouse, or handed over without ever entering it.
 */
enum WarehouseState: string
{
    case Waiting = 'waiting';
    case Arrived = 'arrived';
    case Delivered = 'delivered';
    case DeliveredDirectly = 'delivered_directly';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $state): string => $state->value, self::cases());
    }

    /**
     * Values that count as "no longer waiting": the goods are here or gone to the customer.
     *
     * @return list<string>
     */
    public static function completeValues(): array
    {
        return [self::Arrived->value, self::Delivered->value, self::DeliveredDirectly->value];
    }

    /**
     * @return list<string>
     */
    public static function deliveredValues(): array
    {
        return [self::Delivered->value, self::DeliveredDirectly->value];
    }

    public function isComplete(): bool
    {
        return $this !== self::Waiting;
    }

    public function isDelivered(): bool
    {
        return $this === self::Delivered || $this === self::DeliveredDirectly;
    }

    /**
     * Forward moves: waiting to arrived or delivered directly, arrived to delivered.
     */
    public function canMoveTo(self $target): bool
    {
        return match ($this) {
            self::Waiting => in_array($target, [self::Arrived, self::DeliveredDirectly], true),
            self::Arrived => $target === self::Delivered,
            default => false,
        };
    }

    /**
     * The step an undo goes back to.
     */
    public function previous(): ?self
    {
        return match ($this) {
            self::Arrived, self::DeliveredDirectly => self::Waiting,
            self::Delivered => self::Arrived,
            self::Waiting => null,
        };
    }
}
