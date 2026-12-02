<?php

namespace App\Actions\Warehouse;

use App\Actions\Media\SyncImages;
use App\Enums\PreformStatus;
use App\Enums\StockKind;
use App\Models\FurnitureModel;
use App\Models\Preform;
use App\Models\StockItem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Create or update goods in the warehouse ("Add goods"): the item, its pieces
 * and its photos in one transaction. A catalogue model gives its name when
 * none is typed; the name is always stored, so the item keeps reading right if
 * the model is renamed. Customer goods need a customer and may name one of that
 * customer's preforms (locked while it is linked); showroom stock has neither.
 * An update is one activity entry: the changed fields, the pieces and the photos.
 */
class SaveStockItem
{
    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>  $pieces
     * @param  list<UploadedFile>  $images
     * @param  list<int>  $removeImages
     */
    public static function handle(
        ?StockItem $item,
        array $attributes,
        array $pieces,
        array $images,
        array $removeImages,
        ?int $creatorId,
    ): StockItem {
        return DB::transaction(function () use ($item, $attributes, $pieces, $images, $removeImages, $creatorId): StockItem {
            $isNew = $item === null;
            $item ??= new StockItem;
            $before = $isNew ? [] : StockItem::extractChanges($item);
            $piecesBefore = $isNew ? '' : $item->load('pieces')->piecesSummary();

            // Sold or taken out on a date: the date in can't move past it.
            if (! $isNew && $item->status_changed_on !== null && (string) $attributes['stocked_on'] > $item->status_changed_on->toDateString()) {
                throw ValidationException::withMessages(['stocked_on' => __('warehouse.stock.errors.after_status_change')]);
            }

            $attributes = self::withOwner(self::withName($attributes));

            if ($attributes['preform_id'] !== null) {
                self::lockPreformOf((int) $attributes['customer_id'], (int) $attributes['preform_id']);
            }

            if (! $isNew) {
                $item->disableLogging();
            }

            $item->fill($attributes);
            $item->created_by ??= $creatorId;
            $item->save();
            $item->enableLogging();

            $item->pieces()->delete();
            $item->pieces()->createMany(array_map(
                fn (array $piece, int $index): array => [...$piece, 'position' => $index],
                $pieces,
                array_keys($pieces),
            ));

            $photoChange = SyncImages::handle($item, $images, $removeImages);

            if (! $isNew) {
                self::logUpdate($item, $before, $piecesBefore, $photoChange);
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
     * Showroom stock belongs to nobody: a customer, a preform or a reason that
     * came with it is dropped.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private static function withOwner(array $attributes): array
    {
        if (($attributes['kind'] ?? null) !== StockKind::CustomerGoods->value) {
            $attributes['customer_id'] = null;
            $attributes['preform_id'] = null;
            $attributes['reason'] = null;
        }

        $attributes['preform_id'] ??= null;

        return $attributes;
    }

    /**
     * The preform must be this customer's and still live; it is locked so a
     * cancel or a customer change can't slip in meanwhile.
     */
    private static function lockPreformOf(int $customerId, int $preformId): void
    {
        $preform = Preform::query()->lockForUpdate()->find($preformId);

        if ($preform === null || $preform->customer_id !== $customerId || $preform->status === PreformStatus::Cancelled) {
            throw ValidationException::withMessages(['preform_id' => __('warehouse.stock.errors.preform_unavailable')]);
        }
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array{old: string|null, new: string|null}|null  $photoChange
     */
    private static function logUpdate(StockItem $item, array $before, string $piecesBefore, ?array $photoChange): void
    {
        $after = StockItem::extractChanges($item->refresh());
        $changes = ['attributes' => [], 'old' => []];

        foreach ($after as $field => $value) {
            if (($before[$field] ?? null) !== $value) {
                $changes['attributes'][$field] = $value;
                $changes['old'][$field] = $before[$field] ?? null;
            }
        }

        $piecesAfter = $item->load('pieces')->piecesSummary();

        if ($piecesAfter !== $piecesBefore) {
            $changes['attributes']['pieces'] = $piecesAfter === '' ? null : $piecesAfter;
            $changes['old']['pieces'] = $piecesBefore === '' ? null : $piecesBefore;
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
