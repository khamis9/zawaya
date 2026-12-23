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
        $item->loadMissing(['furnitureModel.pieces', 'furnitureModel.media', 'supplierItem', 'pieces.piece', 'media']);

        $model = $item->furnitureModel;
        $supplierItem = $item->supplierItem;

        $stock = new StockItem;
        $stock->fill([
            'furniture_model_id' => $item->furniture_model_id,
            'name' => $item->displayName(),
            'category' => $model !== null ? $model->category : ($supplierItem === null ? null : $supplierItem->category),
            'quantity' => $item->quantity,
            'color' => $item->color,
            'stocked_on' => $date,
            'notes' => __('showroom_display.stock_note'),
        ]);
        $stock->forceFill(['showroom_display_item_id' => $item->id, 'created_by' => $userId]);
        $stock->save();
        $stock->pieces()->createMany(self::pieces($item));

        $photo = $item->photo() ?? $item->furnitureModel?->photo();

        if ($photo !== null) {
            SyncPhoto::allowLargeImages();
            $photo->copy($stock, 'images');
        }

        $old = ['status' => $item->status->value, 'status_changed_on' => $item->status_changed_on?->toDateString(), 'stock_item_id' => null];

        $item->disableLogging();
        $item->forceFill([
            'status' => DisplayStatus::Removed,
            'status_changed_on' => $date,
            'sale_channel' => null,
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
     * What the stock is made of, as piece rows: the displayed pieces with
     * their quantities, or the model's pieces (one each) for a full set.
     *
     * @return list<array<string, mixed>>
     */
    private static function pieces(ShowroomDisplayItem $item): array
    {
        // An item with no model (a supplier's item, or one with a free name) keeps
        // its own pieces; with none, the stock is the item itself, one piece.
        if ($item->furnitureModel === null && $item->pieces->isEmpty()) {
            return [['name' => $item->displayName(), 'quantity' => 1, 'position' => 0]];
        }

        if ($item->pieces->isNotEmpty()) {
            return array_values($item->pieces->values()->map(fn (ShowroomDisplayItemPiece $piece, int $index): array => [
                'furniture_model_piece_id' => $piece->furniture_model_piece_id,
                'name' => $piece->piece_name,
                // Each piece reads its own catalog piece, which may belong to another model.
                'size_type' => $piece->piece?->size_type,
                'quantity' => $piece->quantity,
                'length_cm' => $piece->piece?->length_cm,
                'depth_cm' => $piece->piece?->depth_cm,
                'position' => $index,
            ])->all());
        }

        $pieces = $item->furnitureModel->pieces->values();

        if ($pieces->isEmpty()) {
            return [['name' => __('showroom_display.full_set'), 'quantity' => 1, 'position' => 0]];
        }

        return array_values($pieces->map(fn ($piece, int $index): array => [
            'furniture_model_piece_id' => $piece->id,
            'name' => $piece->name,
            'size_type' => $piece->size_type,
            'quantity' => 1,
            'length_cm' => $piece->length_cm,
            'depth_cm' => $piece->depth_cm,
            'position' => $index,
        ])->all());
    }
}
