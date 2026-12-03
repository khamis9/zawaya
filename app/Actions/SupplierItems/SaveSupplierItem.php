<?php

namespace App\Actions\SupplierItems;

use App\Actions\Media\SyncImages;
use App\Models\SupplierItem;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Create or update a supplier item with its photos. Prices the person may not
 * see are not taken from their input, so the stored ones are kept.
 */
class SaveSupplierItem
{
    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<UploadedFile>  $images
     * @param  list<int>  $removeIds
     */
    public static function handle(?SupplierItem $item, array $attributes, array $images, array $removeIds, User $actor): SupplierItem
    {
        return DB::transaction(function () use ($item, $attributes, $images, $removeIds, $actor): SupplierItem {
            $isNew = $item === null;
            $item ??= new SupplierItem(['supplier_id' => $attributes['supplier_id']]);

            if (! SupplierItem::seesBuyPrice($actor)) {
                unset($attributes['buy_price']);
            }

            if (! SupplierItem::seesSalePrices($actor)) {
                unset($attributes['wholesale_price'], $attributes['retail_price']);
            }

            if ($isNew) {
                $item->created_by = $actor->id;
            }

            $item->fill($attributes)->save();

            $change = SyncImages::handle($item, $images, $removeIds);

            if (! $isNew && $change !== null) {
                activity('supplier_items')
                    ->performedOn($item)
                    ->event('updated')
                    ->withChanges(['attributes' => ['images' => $change['new']], 'old' => ['images' => $change['old']]])
                    ->log('updated');
            }

            return $item->load(['supplier', 'media']);
        });
    }
}
