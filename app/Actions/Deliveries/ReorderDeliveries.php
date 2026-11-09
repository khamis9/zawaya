<?php

namespace App\Actions\Deliveries;

use App\Models\Preform;
use App\Support\DeliverySchedule;
use Illuminate\Support\Facades\DB;

/**
 * Put one day's deliveries in the order the team will drive them. The new
 * order must list every delivery of that day exactly once; otherwise nothing
 * changes (the screen was out of date).
 */
class ReorderDeliveries
{
    /**
     * @param  list<int>  $orderedIds
     * @return bool Whether the order was applied
     */
    public static function handle(string $date, array $orderedIds): bool
    {
        return DB::transaction(function () use ($date, $orderedIds): bool {
            $current = DeliverySchedule::onDay($date)->lockForUpdate()->get();
            $before = $current->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();

            $sameDeliveries = count($orderedIds) === count($before)
                && array_diff($orderedIds, $before) === []
                && count(array_unique($orderedIds)) === count($orderedIds);

            if (! $sameDeliveries) {
                return false;
            }

            $before = array_flip($before);

            foreach ($orderedIds as $index => $id) {
                /** @var Preform $preform */
                $preform = $current->firstWhere('id', $id);
                $place = $index + 1;
                $wasPlace = $before[$id] + 1;

                $preform->forceFill(['delivery_position' => $place])->saveQuietly();

                if ($place !== $wasPlace) {
                    activity('preforms')
                        ->performedOn($preform)
                        ->event('updated')
                        ->withChanges([
                            'attributes' => ['delivery_position' => $place],
                            'old' => ['delivery_position' => $wasPlace],
                        ])
                        ->log('updated');
                }
            }

            return true;
        });
    }
}
