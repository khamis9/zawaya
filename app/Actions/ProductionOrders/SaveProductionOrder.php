<?php

namespace App\Actions\ProductionOrders;

use App\Actions\Media\SyncImages;
use App\Enums\ProductionOrderType;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderItem;
use App\Support\Notifier;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Create or update a production order with its rows and photos. An update is
 * one activity entry; a real change to a sent order flags it "Updated after sending".
 */
class SaveProductionOrder
{
    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array{id: int|null, attributes: array<string, mixed>, images: list<UploadedFile>, remove_images: list<int>}>  $items
     * @param  list<UploadedFile>  $images
     * @param  list<int>  $removeImages
     * @param  (Closure(ProductionOrder): list<array{old: string|null, new: string|null}>)|null  $copyImages  copies photos onto the order and returns the changes, for the same activity entry
     */
    public static function handle(
        ?ProductionOrder $order,
        Preform $preform,
        array $attributes,
        array $items,
        array $images,
        array $removeImages,
        ?int $actorId,
        ?Closure $copyImages = null,
    ): ProductionOrder {
        return DB::transaction(function () use ($order, $preform, $attributes, $items, $images, $removeImages, $actorId, $copyImages): ProductionOrder {
            $isNew = $order === null;
            $order ??= new ProductionOrder;
            $before = $isNew ? [] : ProductionOrder::extractChanges($order);
            $typeBefore = $isNew ? null : $order->type;
            $itemsBefore = $isNew ? '' : self::summary($order);

            if ($isNew) {
                $order->preform_id = $preform->id;
                $order->created_by = $actorId;
            } else {
                $order->disableLogging();
            }

            $order->fill($attributes)->save();
            $order->enableLogging();

            // Saving is how the showroom answers a review flag.
            if (! $isNew && $order->review_flagged_at !== null) {
                $order->review_baseline = null;
                $order->review_flagged_at = null;
                $order->saveQuietly();
            }

            $imageChanges = self::syncItems($order, $items);
            $orderImages = SyncImages::handle($order, $images, $removeImages);

            if ($orderImages !== null) {
                $imageChanges[] = $orderImages;
            }

            if ($copyImages !== null) {
                $imageChanges = [...$imageChanges, ...$copyImages($order)];
            }

            if (! $isNew) {
                self::logUpdate($order, $before, $typeBefore, $itemsBefore, $imageChanges, $actorId);
            }

            return $order;
        });
    }

    /**
     * What the order contains, e.g. "2 × Large, 1 × Pouf".
     */
    public static function summary(ProductionOrder $order): string
    {
        return $order->items()->get()
            ->map(fn (ProductionOrderItem $item): string => $item->summary())
            ->implode(', ');
    }

    /**
     * @param  list<array{id: int|null, attributes: array<string, mixed>, images: list<UploadedFile>, remove_images: list<int>}>  $items
     * @return list<array{old: string|null, new: string|null}>
     */
    private static function syncItems(ProductionOrder $order, array $items): array
    {
        $existing = $order->items()->get()->keyBy('id');
        $kept = [];
        $imageChanges = [];

        foreach ($items as $position => $data) {
            /** @var ProductionOrderItem $item */
            $item = $existing->get($data['id']) ?? $order->items()->make();
            $item->fill([...$data['attributes'], 'position' => $position])->save();
            $kept[] = $item->id;

            $change = SyncImages::handle($item, $data['images'], $data['remove_images']);

            if ($change !== null) {
                $imageChanges[] = $change;
            }
        }

        // One by one, so each removed row's photos are deleted with it.
        $existing->except($kept)->each->delete();

        return $imageChanges;
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  list<array{old: string|null, new: string|null}>  $imageChanges
     */
    private static function logUpdate(ProductionOrder $order, array $before, ?ProductionOrderType $typeBefore, string $itemsBefore, array $imageChanges, ?int $actorId): void
    {
        $after = ProductionOrder::extractChanges($order->refresh());
        $changes = ['attributes' => [], 'old' => []];

        foreach ($after as $field => $value) {
            if (($before[$field] ?? null) !== $value) {
                $changes['attributes'][$field] = $value;
                $changes['old'][$field] = $before[$field] ?? null;
            }
        }

        if ($typeBefore !== $order->type) {
            $changes['attributes']['order_type'] = $order->type->value;
            $changes['old']['order_type'] = $typeBefore?->value;
        }

        $itemsAfter = self::summary($order);

        if ($itemsAfter !== $itemsBefore) {
            $changes['attributes']['items'] = $itemsAfter === '' ? null : $itemsAfter;
            $changes['old']['items'] = $itemsBefore === '' ? null : $itemsBefore;
        }

        if ($imageChanges !== []) {
            $changes['attributes']['images'] = implode(', ', array_filter(array_column($imageChanges, 'new'))) ?: null;
            $changes['old']['images'] = implode(', ', array_filter(array_column($imageChanges, 'old'))) ?: null;
        }

        if ($changes['attributes'] === []) {
            return;
        }

        if ($order->sent_at !== null) {
            $order->updated_after_sending_at = now();
            $order->saveQuietly();

            Notifier::productionOrderUpdated($order, $actorId);
        }

        activity('production_orders')
            ->performedOn($order)
            ->event('updated')
            ->withChanges($changes)
            ->log('updated');
    }
}
