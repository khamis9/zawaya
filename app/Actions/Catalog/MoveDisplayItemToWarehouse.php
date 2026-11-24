<?php

namespace App\Actions\Catalog;

use App\Actions\Media\SyncPhoto;
use App\Enums\DisplayStatus;
use App\Models\ShowroomDisplayItem;
use App\Models\ShowroomDisplayItemPiece;
use App\Models\StockItem;

/**
 * A display item leaves the floor for the warehouse: it becomes a ready-stock
 * item (same model, pieces and quantities, colour, the item's photo or else
 * the model's, dated the day it left), and the two point at each other. Runs
 * inside ChangeDisplayItemStatus's transaction, with the item locked. Both
 * sides are logged by hand.
 *
 * The item's stored status is `removed`; the screens call it "Moved to warehouse".
 */
class MoveDisplayItemToWarehouse
{
    public static function handle(ShowroomDisplayItem $item, string $date, ?int $userId): ShowroomDisplayItem
    {
        $item->loadMissing(['furnitureModel.pieces', 'furnitureModel.media', 'pieces', 'media']);

        $stock = new StockItem;
        $stock->fill([
            'furniture_model_id' => $item->furniture_model_id,
            'name' => $item->furnitureModel->name,
            'quantity' => 1,
            'contents' => self::contents($item),
            'color' => $item->color,
            'stocked_on' => $date,
            'notes' => __('showroom_display.stock_note'),
        ]);
        $stock->forceFill(['showroom_display_item_id' => $item->id, 'created_by' => $userId]);
        $stock->save();

        $photo = $item->photo() ?? $item->furnitureModel->photo();

        if ($photo !== null) {
            SyncPhoto::allowLargeImages();
            $photo->copy($stock, 'photo');
        }

        $old = ['status' => $item->status->value, 'status_changed_on' => $item->status_changed_on?->toDateString(), 'stock_item_id' => null];

        $item->disableLogging();
        $item->forceFill([
            'status' => DisplayStatus::Removed,
            'status_changed_on' => $date,
            'stock_item_id' => $stock->id,
        ])->save();
        $item->enableLogging();

        activity('showroom_display')
            ->performedOn($item)
            ->event('moved_to_warehouse')
            ->withChanges([
                'attributes' => ['status' => DisplayStatus::Removed->value, 'status_changed_on' => $date, 'stock_item_id' => $stock->id],
                'old' => $old,
            ])
            ->log('moved_to_warehouse');

        activity('stock')
            ->performedOn($stock)
            ->event('moved_from_showroom')
            ->withChanges(['attributes' => ['showroom_display_item_id' => $item->id], 'old' => ['showroom_display_item_id' => null]])
            ->log('moved_from_showroom');

        return $item;
    }

    /**
     * What the stock is made of: the displayed pieces with their quantities,
     * or the model's piece names for a full set.
     */
    private static function contents(ShowroomDisplayItem $item): string
    {
        if ($item->pieces->isNotEmpty()) {
            return $item->pieces
                ->map(fn (ShowroomDisplayItemPiece $piece): string => $piece->quantity.' × '.$piece->piece_name)
                ->implode(', ');
        }

        $names = $item->furnitureModel->pieces->pluck('name');

        return $names->isEmpty() ? __('showroom_display.full_set') : $names->implode(', ');
    }
}
