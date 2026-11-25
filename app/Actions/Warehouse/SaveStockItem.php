<?php

namespace App\Actions\Warehouse;

use App\Actions\Media\SyncPhoto;
use App\Models\FurnitureModel;
use App\Models\StockItem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Create or update a piece of ready stock with its photo. A catalogue model
 * gives its name when none is typed; the name is always stored, so the item
 * keeps reading right if the model is renamed. An update is one activity
 * entry: the changed fields and the photo change.
 */
class SaveStockItem
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function handle(
        ?StockItem $item,
        array $attributes,
        ?UploadedFile $photo,
        bool $removePhoto,
        ?int $creatorId,
    ): StockItem {
        return DB::transaction(function () use ($item, $attributes, $photo, $removePhoto, $creatorId): StockItem {
            $isNew = $item === null;
            $item ??= new StockItem;
            $before = $isNew ? [] : StockItem::extractChanges($item);

            // Sold or taken out on a date: the date in can't move past it.
            if (! $isNew && $item->status_changed_on !== null && (string) $attributes['stocked_on'] > $item->status_changed_on->toDateString()) {
                throw ValidationException::withMessages(['stocked_on' => __('warehouse.stock.errors.after_status_change')]);
            }

            if (! $isNew) {
                $item->disableLogging();
            }

            $item->fill(self::withName($attributes));
            $item->created_by ??= $creatorId;
            $item->save();
            $item->enableLogging();

            $photoChange = SyncPhoto::handle($item, $photo, $removePhoto);

            if (! $isNew) {
                self::logUpdate($item, $before, $photoChange);
            }

            return $item;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private static function withName(array $attributes): array
    {
        if (blank($attributes['name'] ?? null) && filled($attributes['furniture_model_id'] ?? null)) {
            $attributes['name'] = (string) FurnitureModel::withTrashed()->whereKey((int) $attributes['furniture_model_id'])->value('name');
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array{old: string|null, new: string|null}|null  $photoChange
     */
    private static function logUpdate(StockItem $item, array $before, ?array $photoChange): void
    {
        $after = StockItem::extractChanges($item->refresh());
        $changes = ['attributes' => [], 'old' => []];

        foreach ($after as $field => $value) {
            if (($before[$field] ?? null) !== $value) {
                $changes['attributes'][$field] = $value;
                $changes['old'][$field] = $before[$field] ?? null;
            }
        }

        if ($photoChange !== null) {
            $changes['attributes']['photo'] = $photoChange['new'];
            $changes['old']['photo'] = $photoChange['old'];
        }

        if ($changes['attributes'] === []) {
            return;
        }

        activity('stock')
            ->performedOn($item)
            ->event('updated')
            ->withChanges($changes)
            ->log('updated');
    }
}
