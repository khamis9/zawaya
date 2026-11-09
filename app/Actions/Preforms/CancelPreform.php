<?php

namespace App\Actions\Preforms;

use App\Enums\PreformStatus;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Cancel a preform and all its production orders. Payments stay recorded as
 * they are; refunds come with customer accounts.
 */
class CancelPreform
{
    public static function handle(Preform $preform, string $reason, User $actor): void
    {
        DB::transaction(function () use ($preform, $reason, $actor): void {
            $previous = $preform->status;

            $preform->status = PreformStatus::Cancelled;
            $preform->cancel_reason = $reason;
            $preform->cancelled_at = now();
            $preform->cancelled_by = $actor->id;
            $preform->save();

            activity('preforms')
                ->performedOn($preform)
                ->event('cancelled')
                ->withChanges([
                    'attributes' => ['preform_status' => PreformStatus::Cancelled->value],
                    'old' => ['preform_status' => $previous->value],
                ])
                ->withProperties(['note' => $reason])
                ->log('cancelled');

            $preform->productionOrders()->whereNull('cancelled_at')->get()->each(function (ProductionOrder $order) use ($reason): void {
                $order->cancelled_at = now();
                $order->cancel_reason = $reason;
                $order->cancelled_with_preform = true;
                $order->saveQuietly();

                activity('production_orders')
                    ->performedOn($order)
                    ->event('cancelled')
                    ->withProperties(['note' => $reason])
                    ->log('cancelled');
            });
        });
    }
}
