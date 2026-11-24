<?php

namespace App\Actions\ProductionOrders;

use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Support\Notifier;

/**
 * The production orders of preform lines that were removed no longer apply.
 * A draft is deleted; a sent order is cancelled with the reason, so the factory
 * sees it cancelled (and is notified). A line that only changed is flagged instead.
 */
class RetireProductionOrders
{
    /**
     * @param  list<int>  $lineIds
     */
    public static function handle(Preform $preform, array $lineIds, string $reason, ?int $actorId = null): void
    {
        if ($lineIds === []) {
            return;
        }

        $cancelled = ProductionOrder::query()
            ->whereIn('preform_line_id', $lineIds)
            ->whereNull('cancelled_at')
            ->get()
            ->filter(function (ProductionOrder $order) use ($reason): bool {
                if ($order->sent_at === null) {
                    $order->delete();

                    activity('production_orders')->performedOn($order)->event('removed')->withProperties(['note' => $reason])->log('removed');

                    return false;
                }

                CancelProductionOrder::handle($order, $reason);

                return true;
            })
            ->values();

        Notifier::productionOrdersCancelled($preform, $cancelled, $actorId);
    }
}
