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

            $preform->productionOrders()->whereNotNull('cancelled_at')->get()->each(function (ProductionOrder $order): void {
                $order->cancelled_at = null;
                $order->saveQuietly();

                activity('production_orders')
                    ->performedOn($order)
                    ->event('reinstated')
                    ->log('reinstated');
            });
        });
    }
}
