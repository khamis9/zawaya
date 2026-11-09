<?php

namespace App\Actions\Preforms;

use App\Enums\PreformStatus;
use App\Models\Preform;
use App\Models\ProductionOrder;
use Illuminate\Support\Facades\DB;

/**
 * Bring a cancelled preform back to active. Its production orders return to
 * what they were before the cancellation (draft or sent).
 */
class RestoreCancelledPreform
{
    public static function handle(Preform $preform): void
    {
        DB::transaction(function () use ($preform): void {
            $preform->status = PreformStatus::Active;
            $preform->cancel_reason = null;
            $preform->cancelled_at = null;
            $preform->cancelled_by = null;
            $preform->save();

            activity('preforms')
                ->performedOn($preform)
                ->event('reinstated')
                ->withChanges([
                    'attributes' => ['preform_status' => PreformStatus::Active->value],
                    'old' => ['preform_status' => PreformStatus::Cancelled->value],
                ])
                ->log('reinstated');

            // Orders cancelled before the preform was (a removed line) stay cancelled.
            $preform->productionOrders()->where('cancelled_with_preform', true)->get()->each(function (ProductionOrder $order): void {
                $order->cancelled_at = null;
                $order->cancel_reason = null;
                $order->cancelled_with_preform = false;
                $order->saveQuietly();

                activity('production_orders')
                    ->performedOn($order)
                    ->event('reinstated')
                    ->log('reinstated');
            });
        });
    }
}
