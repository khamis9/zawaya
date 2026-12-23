<?php

namespace App\Actions\Catalog;

use App\Actions\Media\SyncPhoto;
use App\Enums\DisplayStatus;
use App\Enums\SaleUnit;
use App\Enums\StockKind;
use App\Enums\StockStatus;
use App\Models\FurnitureModelPiece;
use App\Models\ShowroomDisplayItem;
use App\Models\StockItem;
use App\Models\StockItemPiece;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Put some of a piece of showroom stock on the showroom floor: a display item
 * is made from it (its model or free name, colour, notes, pieces with their own
 * models, first photo), with the quantity, price and date from the form. The
 * stock is reduced by that quantity; when none is left it is marked removed.
 * One transaction with the stock row locked, both sides logged. The display
 * item is not linked to the stock (stock that came from the floor goes back
 * with "Return to showroom" instead).
 */
class PutStockInShowroom
{
    public static function handle(StockItem $stock, string $date, string $price, ?int $quantity, ?int $userId): ShowroomDisplayItem
    {
        return DB::transaction(function () use ($stock, $date, $price, $quantity, $userId): ShowroomDisplayItem {
            /** @var StockItem $fresh */
            $fresh = StockItem::withTrashed()->lockForUpdate()->findOrFail($stock->id);

            if (
                $fresh->trashed()
                || $fresh->status !== StockStatus::InStock
                || $fresh->kind !== StockKind::ShowroomStock
                || $fresh->showroom_display_item_id !== null
            ) {
                throw ValidationException::withMessages(['status' => __('warehouse.stock.errors.cannot_put_in_showroom')]);
            }

            $count = $quantity ?? 1;

            if ($count < 1 || $count > $fresh->quantity) {
                throw ValidationException::withMessages(['quantity' => __('warehouse.stock.errors.quantity_unavailable', ['max' => $fresh->quantity])]);
            }

            if ($date < $fresh->stocked_on->toDateString()) {
                throw ValidationException::withMessages(['date' => __('warehouse.stock.errors.before_received')]);
            }

            $fresh->load('pieces');
            $catalogModels = FurnitureModelPiece::query()
                ->whereIn('id', $fresh->pieces->pluck('furniture_model_piece_id')->filter()->all())
                ->pluck('furniture_model_id', 'id');

            $pieces = array_values($fresh->pieces->map(fn (StockItemPiece $piece): array => [
                'furniture_model_piece_id' => $catalogModels->has($piece->furniture_model_piece_id) ? $piece->furniture_model_piece_id : null,
                'furniture_model_id' => $catalogModels->get($piece->furniture_model_piece_id),
                'piece_name' => $piece->name,
                'quantity' => $piece->quantity,
            ])->all());

            $item = SaveShowroomDisplayItem::handle(
                null,
                [
                    'furniture_model_id' => $fresh->furniture_model_id,
                    'supplier_item_id' => null,
                    'item_name' => $fresh->furniture_model_id === null ? $fresh->name : null,
                    'sale_unit' => $pieces === [] ? SaleUnit::Set : SaleUnit::Pieces,
                    'quantity' => $count,
                    'color' => $fresh->color,
                    'price' => $price,
                    'displayed_on' => $date,
                    'status' => DisplayStatus::OnDisplay,
                    'notes' => $fresh->notes,
                ],
                $pieces,
                null,
                false,
                $userId,
            );

            $photo = $fresh->getFirstMedia('images');

            if ($photo !== null) {
                SyncPhoto::allowLargeImages();
                $photo->copy($item, 'photo');
            }

            $old = ['quantity' => $fresh->quantity, 'status' => $fresh->status->value];
            $remaining = $fresh->quantity - $count;

            $fresh->disableLogging();

            if ($remaining > 0) {
                $fresh->forceFill(['quantity' => $remaining])->save();
                $new = ['quantity' => $remaining, 'status' => $fresh->status->value];
            } else {
                // Nothing is left in the warehouse: the record stays as it was and is marked removed.
                $fresh->forceFill([
                    'status' => StockStatus::Removed,
                    'status_changed_on' => $date,
                    'status_note' => __('warehouse.stock.moved_to_showroom_note'),
                ])->save();
                $new = ['quantity' => $fresh->quantity, 'status' => StockStatus::Removed->value];
            }

            $fresh->enableLogging();

            activity('stock')
                ->performedOn($fresh)
                ->event('put_in_showroom')
                ->withChanges(['attributes' => $new, 'old' => $old])
                ->log('put_in_showroom');

            activity('showroom_display')
                ->performedOn($item)
                ->event('moved_from_stock')
                ->withChanges(['attributes' => ['quantity' => $count], 'old' => ['quantity' => null]])
                ->log('moved_from_stock');

            return $item;
        });
    }
}
