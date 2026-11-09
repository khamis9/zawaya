<?php

namespace App\Actions\ProductionOrders;

use App\Models\ProductionOrder;

/**
 * The production orders of preform lines that were removed or changed no
 * longer apply. A draft is deleted; a sent order is cancelled with the reason,
 * so the factory sees it cancelled.
 */
class RetireProductionOrders
{
    /**
     * @param  list<int>  $lineIds
     */
    public static function handle(array $lineIds, string $reason): void
    {
        if ($lineIds === []) {
            return;
        }

        ProductionOrder::query()
            ->whereIn('preform_line_id', $lineIds)
            ->whereNull('cancelled_at')
            ->get()
            ->each(function (ProductionOrder $order) use ($reason): void {
                if ($order->sent_at === null) {
                    $order->delete();

                    activity('production_orders')->performedOn($order)->event('removed')->withProperties(['note' => $reason])->log('removed');

                    return;
                }

                CancelProductionOrder::handle($order, $reason);
            });
    }
}
