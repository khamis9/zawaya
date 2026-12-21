<?php

namespace App\Actions\Catalog;

use App\Enums\DisplayStatus;
use App\Enums\PreformStatus;
use App\Enums\SaleChannel;
use App\Models\Customer;
use App\Models\Preform;
use App\Models\ShowroomDisplayItem;
use App\Models\StockItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Move a showroom display item on: sold (to a customer, optionally on one of
 * their preforms), moved to the warehouse (which makes a ready-stock item, see
 * MoveDisplayItemToWarehouse) or put back on display. Each change is one
 * transaction with the item locked, and is logged.
 *
 * The stored value for "moved to the warehouse" is still `removed`.
 */
class ChangeDisplayItemStatus
{
    public static function handle(
        ShowroomDisplayItem $item,
        DisplayStatus $target,
        string $date,
        ?int $customerId,
        ?int $preformId,
        ?int $userId,
        ?SaleChannel $saleChannel = null,
    ): ShowroomDisplayItem {
        return DB::transaction(function () use ($item, $target, $date, $customerId, $preformId, $userId, $saleChannel): ShowroomDisplayItem {
            /** @var ShowroomDisplayItem $fresh */
            $fresh = ShowroomDisplayItem::withTrashed()->lockForUpdate()->findOrFail($item->id);

            // Sold or moved only from the floor; back on display only from sold or moved.
            if ($fresh->trashed() || ($target === DisplayStatus::OnDisplay) === ($fresh->status === DisplayStatus::OnDisplay)) {
                throw ValidationException::withMessages(['status' => __('showroom_display.errors.invalid_status_change')]);
            }

            // It can't be sold or moved before it was put on the floor.
            if ($target !== DisplayStatus::OnDisplay && $date < $fresh->displayed_on->toDateString()) {
                throw ValidationException::withMessages(['date' => __('showroom_display.errors.before_displayed')]);
            }

            return match ($target) {
                DisplayStatus::Sold => self::sell($fresh, $date, $customerId, $preformId, $saleChannel),
                DisplayStatus::Removed => MoveDisplayItemToWarehouse::handle($fresh, $date, $userId),
                DisplayStatus::OnDisplay => self::putBack($fresh, $date, $userId),
            };
        });
    }

    private static function sell(ShowroomDisplayItem $item, string $date, ?int $customerId, ?int $preformId, ?SaleChannel $saleChannel): ShowroomDisplayItem
    {
        $customer = $customerId === null ? null : Customer::query()->find($customerId);

        if ($customer === null) {
            throw ValidationException::withMessages(['customer_id' => __('showroom_display.errors.customer_required')]);
        }

        $preform = null;

        if ($preformId !== null) {
            // Locked, so the preform can't move to another customer meanwhile.
            $preform = Preform::query()
                ->where('customer_id', $customer->id)
                ->where('status', '!=', PreformStatus::Cancelled)
                ->lockForUpdate()
                ->find($preformId);

            if ($preform === null) {
                throw ValidationException::withMessages(['preform_id' => __('showroom_display.errors.preform_unavailable')]);
            }
        }

        $item->update([
            'status' => DisplayStatus::Sold,
            'status_changed_on' => $date,
            'sold_customer_id' => $customer->id,
            'sold_preform_id' => $preform?->id,
            'sale_channel' => ($saleChannel ?? SaleChannel::Retail)->value,
        ]);

        return $item;
    }

    private static function putBack(ShowroomDisplayItem $item, string $date, ?int $userId): ShowroomDisplayItem
    {
        // It left for the warehouse: bringing it back also takes that stock out.
        if ($item->status === DisplayStatus::Removed && $item->stock_item_id !== null) {
            return ReturnStockToShowroom::handle(StockItem::withTrashed()->findOrFail($item->stock_item_id), $item, $date, null);
        }

        $item->update([
            'status' => DisplayStatus::OnDisplay,
            'status_changed_on' => null,
            'displayed_on' => $date,
            'sold_customer_id' => null,
            'sold_preform_id' => null,
            'sale_channel' => null,
        ]);

        return $item;
    }
}
