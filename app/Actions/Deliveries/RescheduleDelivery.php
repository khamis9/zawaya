<?php

namespace App\Actions\Deliveries;

use App\Models\Preform;
use App\Support\DeliverySchedule;
use Illuminate\Support\Facades\DB;

/**
 * Move a delivery to another day. This changes the preform's delivery date
 * (so the preform, the log and the production orders all agree), is logged
 * in the preform's activity, and puts the delivery last in its new day.
 */
class RescheduleDelivery
{
    public static function handle(Preform $preform, string $date): void
    {
        DB::transaction(function () use ($preform, $date): void {
            if ($preform->delivery_date->toDateString() === $date) {
                return;
            }

            $position = DeliverySchedule::nextPosition($date);

            // delivery_position isn't logged; delivery_date is, with who and when.
            $preform->forceFill(['delivery_date' => $date, 'delivery_position' => $position])->save();
        });
    }
}
