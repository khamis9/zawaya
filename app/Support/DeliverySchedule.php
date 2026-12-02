<?php

namespace App\Support;

use App\Models\Preform;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What the delivery team brings, and in which order. Every active preform is a
 * delivery on its delivery date. Within a day the order is the one the team
 * set (`delivery_position`); deliveries nobody has placed yet come last, by
 * preform number.
 */
class DeliverySchedule
{
    /**
     * The strip of days is loaded as a window around the day it starts on, so
     * it can slide a while before more days are fetched.
     */
    public const int WINDOW_BEFORE = 14;

    public const int WINDOW_DAYS = 42;

    /**
     * The days of the strip's window for a start day: some days before it, and
     * more ahead than the strip can show at once.
     *
     * @return list<array{date: string, deliveries: Collection<int, Preform>}>
     */
    public static function window(string $start): array
    {
        return self::days(CarbonImmutable::parse($start)->subDays(self::WINDOW_BEFORE)->toDateString(), self::WINDOW_DAYS);
    }

    /**
     * Deliverable preforms of one day, in the day's order.
     *
     * @return Builder<Preform>
     */
    public static function onDay(string $date): Builder
    {
        return self::between($date, $date);
    }

    /**
     * @return Builder<Preform>
     */
    public static function between(string $from, string $to): Builder
    {
        return Preform::query()
            ->deliverable()
            ->whereDate('delivery_date', '>=', $from)
            ->whereDate('delivery_date', '<=', $to)
            ->orderBy('delivery_date')
            ->orderBy('delivery_position')
            ->orderBy('number');
    }

    /**
     * What the screen and the printed sheet show for each delivery.
     *
     * @param  Builder<Preform>  $query
     * @return Builder<Preform>
     */
    public static function withDetails(Builder $query): Builder
    {
        return $query->with(['customer.area', 'lines.pieces'])->withPaid()->withWarehouseProgress();
    }

    /**
     * The days from a date on, each with its deliveries.
     *
     * @return list<array{date: string, deliveries: Collection<int, Preform>}>
     */
    public static function days(string $from, int $count): array
    {
        $start = CarbonImmutable::parse($from);
        $end = $start->addDays($count - 1)->toDateString();
        $byDate = self::withDetails(self::between($from, $end))->get()
            ->groupBy(fn (Preform $preform): string => $preform->delivery_date->toDateString());

        $days = [];

        for ($offset = 0; $offset < $count; $offset++) {
            $date = $start->addDays($offset)->toDateString();
            $days[] = ['date' => $date, 'deliveries' => $byDate->get($date, new Collection)];
        }

        return $days;
    }

    /**
     * The Monday of the week a date falls in (the team works Monday to Sunday).
     */
    public static function weekStart(string $date): string
    {
        return CarbonImmutable::parse($date)->startOfWeek(CarbonImmutable::MONDAY)->toDateString();
    }

    /**
     * Active preforms whose delivery date has passed without being delivered.
     *
     * @return array{count: int, oldest: string|null}
     */
    public static function overdue(): array
    {
        $late = Preform::query()->deliverable()->whereDate('delivery_date', '<', today());
        $oldest = $late->min('delivery_date');

        return [
            'count' => $late->count(),
            'oldest' => $oldest === null ? null : CarbonImmutable::parse((string) $oldest)->toDateString(),
        ];
    }

    /**
     * The place after everything already planned for a day. Deliveries nobody
     * placed yet are given their current place first, so the new one really is last.
     */
    public static function nextPosition(string $date): int
    {
        $position = 0;

        foreach (self::onDay($date)->get() as $preform) {
            $position++;

            if ($preform->delivery_position !== $position) {
                $preform->forceFill(['delivery_position' => $position])->saveQuietly();
            }
        }

        return $position + 1;
    }
}
