<?php

namespace App\Actions\ProductionOrders;

use App\Models\ProductionOrder;

/**
 * Cancel a production order the factory already has, keeping the reason.
 */
class CancelProductionOrder
{
    public static function handle(ProductionOrder $order, string $reason): void
    {
        $order->cancelled_at = now();
        $order->cancel_reason = $reason;
        $order->review_baseline = null;
        $order->review_flagged_at = null;
        $order->saveQuietly();

        activity('production_orders')
            ->performedOn($order)
            ->event('cancelled')
            ->withProperties(['note' => $reason])
            ->log('cancelled');
    }
}
