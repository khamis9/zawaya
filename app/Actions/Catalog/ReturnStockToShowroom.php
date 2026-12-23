<?php

namespace App\Actions\Catalog;

use App\Enums\DisplayStatus;
use App\Enums\StockStatus;
use App\Models\ShowroomDisplayItem;
use App\Models\StockItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The reverse of MoveDisplayItemToWarehouse: the display item that came from
 * the showroom goes back on display (from the given date) and its stock item
 * is marked removed. Used from the stock item ("Return to showroom") and from
 * the display item ("Put back on display"). One transaction, both logged.
 */
class ReturnStockToShowroom
{
    public static function handle(StockItem $stock, ShowroomDisplayItem $item, string $date, ?string $note): ShowroomDisplayItem
    {
        return DB::transaction(function () use ($stock, $item, $date, $note): ShowroomDisplayItem {
            // The same order everywhere (display item, then stock) so two people can't deadlock.
            /** @var ShowroomDisplayItem $item */
            $item = ShowroomDisplayItem::withTrashed()->lockForUpdate()->findOrFail($item->id);
            /** @var StockItem $stock */
            $stock = StockItem::withTrashed()->lockForUpdate()->findOrFail($stock->id);

            if (
                $stock->trashed()
                || $item->trashed()
                || $stock->status !== StockStatus::InStock
                || $item->status !== DisplayStatus::Removed
                || $item->stock_item_id !== $stock->id
            ) {
                throw ValidationException::withMessages(['status' => __('warehouse.stock.errors.cannot_return')]);
            }

            if ($date < $stock->stocked_on->toDateString()) {
                throw ValidationException::withMessages(['date' => __('warehouse.stock.errors.before_received')]);
            }

            $itemOld = ['status' => $item->status->value, 'status_changed_on' => $item->status_changed_on?->toDateString(), 'displayed_on' => $item->displayed_on->toDateString()];

            $item->disableLogging();
            $item->forceFill([
                'status' => DisplayStatus::OnDisplay,
                'status_changed_on' => null,
                'displayed_on' => $date,
                'quantity' => $stock->quantity,
                'sold_customer_id' => null,
                'sold_preform_id' => null,
            ])->save();
            $item->enableLogging();

            activity('showroom_display')
                ->performedOn($item)
                ->event('returned_to_showroom')
                ->withChanges([
                    'attributes' => ['status' => DisplayStatus::OnDisplay->value, 'status_changed_on' => null, 'displayed_on' => $date],
                    'old' => $itemOld,
                ])
                ->log('returned_to_showroom');

            $stockOld = ['status' => $stock->status->value, 'status_changed_on' => $stock->status_changed_on?->toDateString()];

            $stock->disableLogging();
            $stock->forceFill([
                'status' => StockStatus::Removed,
                'status_changed_on' => $date,
                'sold_preform_id' => null,
                'status_note' => filled($note) ? trim((string) $note) : __('warehouse.stock.returned_note'),
            ])->save();
            $stock->enableLogging();

            activity('stock')
                ->performedOn($stock)
                ->event('returned_to_showroom')
                ->withChanges([
                    'attributes' => ['status' => StockStatus::Removed->value, 'status_changed_on' => $date],
                    'old' => $stockOld,
                ])
                ->withProperties(['note' => $stock->status_note])
                ->log('returned_to_showroom');

            return $item;
        });
    }
}
