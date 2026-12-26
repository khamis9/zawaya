<?php

namespace App\Actions\ProductionOrders;

use App\Models\PreformLine;
use App\Models\ProductionOrder;
use App\Support\LineScope;
use Illuminate\Support\Collection;

/**
 * A preform line changed and its production orders can't follow by themselves
 * (SyncOrderWithLine): the goods left the factory, or the line has several
 * orders. They stay as they are and are flagged for the showroom to review. The first change records the line as it was; later
 * ones compare against that, so changing something back clears the flag.
 */
class FlagOrdersForReview
{
    /**
     * @param  Collection<int, ProductionOrder>  $orders
     * @param  array<string, mixed>  $before  the line before this save (LineScope::of)
     */
    public static function handle(PreformLine $line, Collection $orders, array $before): void
    {
        $now = LineScope::of($line);

        $orders->each(function (ProductionOrder $order) use ($before, $now): void {
            $baseline = $order->review_baseline ?? $before;
            $wasFlagged = $order->review_flagged_at !== null;

            if (LineScope::same($baseline, $now)) {
                $order->review_baseline = null;
                $order->review_flagged_at = null;
                $order->saveQuietly();

                return;
            }

            $order->review_baseline = $baseline;
            $order->review_flagged_at ??= now();
            $order->saveQuietly();

            if (! $wasFlagged) {
                activity('production_orders')
                    ->performedOn($order)
                    ->event('flagged_for_review')
                    ->log('flagged_for_review');
            }
        });
    }
}
