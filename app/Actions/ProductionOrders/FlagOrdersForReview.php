<?php

namespace App\Actions\ProductionOrders;

use App\Models\PreformLine;
use App\Models\ProductionOrder;
use App\Support\LineScope;

/**
 * A preform line changed after its production orders were made. The orders
 * stay where they are (the factory keeps working from them) and are flagged for
 * the showroom to review. The first change records the line as it was; later
 * ones compare against that, so changing something back clears the flag.
 */
class FlagOrdersForReview
{
    /**
     * @param  array{quantity: int, sale_unit: string|null, pieces: array<string, int>, photos: list<int>}  $before  the line before this save
     */
    public static function handle(PreformLine $line, array $before): void
    {
        $now = LineScope::of($line);

        ProductionOrder::query()
            ->where('preform_line_id', $line->id)
            ->whereNull('cancelled_at')
            ->get()
            ->each(function (ProductionOrder $order) use ($before, $now): void {
                $baseline = $order->review_baseline ?? $before;
                $wasFlagged = $order->review_flagged_at !== null;

                // A draft gets the line's photos copied (SavePreform), so only a
                // sent order is flagged for them.
                if (LineScope::same($baseline, $now, ignorePhotos: $order->sent_at === null)) {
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
