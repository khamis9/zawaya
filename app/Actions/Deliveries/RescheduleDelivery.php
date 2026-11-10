<?php

namespace App\Actions\Deliveries;

use App\Models\Preform;
use App\Support\DeliverySchedule;
use Illuminate\Support\Facades\DB;

/**
 * Move a delivery to another day. This changes the preform's delivery date
 * (so the preform, the log and the production orders all agree), is logged
 * in the preform's activity, and puts the delivery last in its new day, or at
 * a given place (Undo puts it back where it was).
 */
class RescheduleDelivery
{
    /**
     * @param  int|null  $position  1-based place in the new day; null for last
     */
    public static function handle(Preform $preform, string $date, ?int $position = null): void
    {
        DB::transaction(function () use ($preform, $date, $position): void {
            if ($preform->delivery_date->toDateString() === $date) {
                return;
            }

            $last = DeliverySchedule::nextPosition($date);
            $place = $position === null ? $last : max(1, min($position, $last));

            // Make room: the deliveries from that place on move down one.
            if ($place < $last) {
                DeliverySchedule::onDay($date)->where('delivery_position', '>=', $place)->get()
                    ->each(fn (Preform $other) => $other->forceFill(['delivery_position' => $other->delivery_position + 1])->saveQuietly());
            }

            // delivery_position isn't logged; delivery_date is, with who and when.
            $preform->forceFill(['delivery_date' => $date, 'delivery_position' => $place])->save();
        });
    }

    /**
     * The delivery's place in its current day (1-based), as the schedule shows it.
     */
    public static function placeOf(Preform $preform): int
    {
        $ids = DeliverySchedule::onDay($preform->delivery_date->toDateString())->pluck('id')->values();
        $index = $ids->search($preform->id, strict: true);

        return $index === false ? $ids->count() + 1 : $index + 1;
    }
}
