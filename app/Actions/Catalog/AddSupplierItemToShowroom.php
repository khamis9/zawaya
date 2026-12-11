<?php

namespace App\Actions\Catalog;

use App\Actions\Media\SyncPhoto;
use App\Enums\DisplayStatus;
use App\Enums\SaleUnit;
use App\Models\ShowroomDisplayItem;
use App\Models\SupplierItem;

/**
 * Put a supplier's item on the showroom floor as a full set: no model of ours,
 * priced at the item's retail price (0 when it has none), on display today.
 * Goes through SaveShowroomDisplayItem, so it is logged like any display item.
 */
class AddSupplierItemToShowroom
{
    public static function handle(SupplierItem $supplierItem, ?int $userId): ShowroomDisplayItem
    {
        $item = SaveShowroomDisplayItem::handle(
            null,
            [
                'furniture_model_id' => null,
                'supplier_item_id' => $supplierItem->id,
                'sale_unit' => SaleUnit::Set,
                'color' => null,
                'price' => $supplierItem->retail_price ?? '0',
                'displayed_on' => today()->toDateString(),
                'status' => DisplayStatus::OnDisplay,
                'notes' => null,
            ],
            [],
            null,
            false,
            $userId,
        );

        // Its first photo becomes the display item's own photo (the same copy the warehouse move makes).
        $photo = $supplierItem->getFirstMedia('images');

        if ($photo !== null) {
            SyncPhoto::allowLargeImages();
            $photo->copy($item, 'photo');
        }

        return $item;
    }
}
