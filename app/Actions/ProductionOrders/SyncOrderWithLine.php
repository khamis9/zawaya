<?php

namespace App\Actions\ProductionOrders;

use App\Actions\Media\CopyLinePhotos;
use App\Enums\WarehouseState;
use App\Models\PreformLine;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderItem;
use App\Support\LineScope;
use Illuminate\Support\Collection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * A preform line changed after its production order was made: bring the change,
 * and only the change, onto the order. The rows are built from the line before
 * and after the way a new order's are, and the difference is applied, so what
 * was typed by hand on the order stays.
 *
 * Only a line's single live order still waiting at the factory is updated.
 * Anything else is left as it is and flagged for review (FlagOrdersForReview).
 */
class SyncOrderWithLine
{
    /**
     * @param  PreformLine  $before  the line as it was, with its relations loaded
     * @param  array<string, mixed>  $scopeBefore  LineScope::of the line before
     * @param  iterable<Media>  $addedPhotos  photos added to the line
     * @param  list<int>  $removedPhotoIds  photos removed from the line
     */
    public static function handle(PreformLine $line, PreformLine $before, array $scopeBefore, iterable $addedPhotos, array $removedPhotoIds, ?int $actorId): void
    {
        $orders = ProductionOrder::query()
            ->where('preform_line_id', $line->id)
            ->whereNull('cancelled_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $order = $orders->first();

        if ($order === null) {
            return;
        }

        if ($orders->count() > 1 || $order->warehouse_state !== WarehouseState::Waiting) {
            FlagOrdersForReview::handle($line, $orders, $scopeBefore);

            return;
        }

        $line->load(['pieces.piece', 'pieces.furnitureModel.media', 'furnitureModel.pieces', 'furnitureModel.media']);

        [$items, $complete] = self::items($order, $line, $before);
        $flaggedAt = $order->review_flagged_at;
        $baseline = $order->review_baseline;

        SaveProductionOrder::handle(
            $order,
            $line->preform,
            self::attributes($line, $before),
            $items,
            [],
            [],
            $actorId,
            fn (ProductionOrder $order): array => array_values(array_filter([
                CopyLinePhotos::handle($order, $addedPhotos, $removedPhotoIds),
                self::syncModelPhotos($order, $line, $before),
            ])),
        );

        // The change belongs to rows the showroom had split, removed, renamed
        // or given another quantity: only a person can tell what they become.
        // Saving cleared an earlier flag: it stays, with its baseline, until the
        // quantities match again.
        if (! $complete || ($flaggedAt !== null && ! self::quantitiesMatch($order, $line))) {
            $order->review_flagged_at = $flaggedAt;
            $order->review_baseline = $baseline;
            FlagOrdersForReview::handle($line, collect([$order]), $scopeBefore);
        }
    }

    /**
     * Whether the order has as many of each size or name as the line, however
     * they are split over its rows.
     */
    private static function quantitiesMatch(ProductionOrder $order, PreformLine $line): bool
    {
        $onOrder = [];
        $onLine = [];

        foreach ($order->items()->get() as $item) {
            $key = self::key($item->only('size_type', 'name'));
            $onOrder[$key] = ($onOrder[$key] ?? 0) + $item->quantity;
        }

        foreach (GenerateProductionOrders::rowsFor($line, $order->type) as $row) {
            $key = self::key($row);
            $onLine[$key] = ($onLine[$key] ?? 0) + $row['quantity'];
        }

        // Same keys and totals, in any order.
        return $onOrder == $onLine;
    }

    /**
     * The order's own fields that changed on the line.
     *
     * @return array<string, mixed>
     */
    private static function attributes(PreformLine $line, PreformLine $before): array
    {
        $attributes = [];

        foreach (['model_name' => 'item_name', 'color' => 'color', 'details' => 'notes', 'remarks' => 'remarks'] as $field => $source) {
            if ($line->getAttribute($source) !== $before->getAttribute($source)) {
                $attributes[$field] = $line->getAttribute($source);
            }
        }

        if (self::layoutChanged($line, $before)) {
            $attributes['type'] = GenerateProductionOrders::typeFor($line->category);
        }

        return $attributes;
    }

    private static function layoutChanged(PreformLine $line, PreformLine $before): bool
    {
        return GenerateProductionOrders::typeFor($line->category) !== GenerateProductionOrders::typeFor($before->category);
    }

    /**
     * The order's rows with the line's change applied, as SaveProductionOrder
     * takes them, and whether every change of the line's rows could be applied.
     *
     * @return array{0: list<array{id: int|null, attributes: array<string, mixed>, images: array{}, remove_images: array{}}>, 1: bool}
     */
    private static function items(ProductionOrder $order, PreformLine $line, PreformLine $before): array
    {
        if (self::layoutChanged($line, $before)) {
            return [GenerateProductionOrders::itemsFor($line, GenerateProductionOrders::typeFor($line->category)), true];
        }

        $rowsBefore = GenerateProductionOrders::rowsFor($before, $order->type);
        $rowsAfter = GenerateProductionOrders::rowsFor($line, $order->type);
        $pairs = self::pair($rowsBefore, $rowsAfter);

        $free = $order->items()->get();
        [$kept, $complete] = self::keptRows($free, $rowsBefore, $rowsAfter, $pairs, $line->furniture_model_id !== $before->furniture_model_id);

        // Which of the order's rows each row of the line became.
        $made = array_map(function (array $row) use (&$free): ?ProductionOrderItem {
            return self::take($free, $row);
        }, $rowsBefore);

        $items = $order->items()->get()
            ->mapWithKeys(fn (ProductionOrderItem $item): array => ['item-'.$item->id => self::item($item->id, [])])
            ->all();

        foreach (array_diff(array_keys($rowsBefore), $pairs) as $gone) {
            if (! in_array(self::key($rowsBefore[$gone]), $kept, true)) {
                unset($items['item-'.$made[$gone]?->id]);
            }
        }

        $previous = null;

        foreach ($rowsAfter as $index => $row) {
            $old = $pairs[$index] === null ? null : $rowsBefore[$pairs[$index]];
            $item = $old === null ? null : $made[$pairs[$index]];

            if ($item !== null) {
                $previous = 'item-'.$item->id;
            }

            if (in_array(self::key($old ?? $row), $kept, true)) {
                continue;
            }

            if ($item !== null) {
                $items[$previous] = self::item($item->id, self::rowChanges($item, $old, $row));
            } elseif ($old === null) {
                $items = self::insertAfter($items, $previous, 'new-'.$index, self::item(null, $row));
                $previous = 'new-'.$index;
            }
        }

        return [array_values($items), $complete];
    }

    /**
     * The sizes and names whose quantity changed on the line but whose rows on
     * the order are no longer the ones the line made (split, removed, renamed,
     * added or given another quantity by hand). Those rows are left alone; the
     * change is only settled when they already add up to the line's new total.
     * Split rows are also left alone when their name or model changed.
     *
     * @param  Collection<int, ProductionOrderItem>  $items
     * @param  list<array<string, mixed>>  $before
     * @param  list<array<string, mixed>>  $after
     * @param  array<int, int|null>  $pairs
     * @return array{0: list<string>, 1: bool}
     */
    private static function keptRows(Collection $items, array $before, array $after, array $pairs, bool $modelChanged): array
    {
        $old = [];
        $changed = [];
        $new = [];
        $onOrder = [];

        foreach ($before as $row) {
            $old[self::key($row)][] = $row['quantity'];
        }

        foreach ($after as $index => $row) {
            $from = $pairs[$index] === null ? $row : $before[$pairs[$index]];
            $new[self::key($from)][] = $row['quantity'];

            // Another name, or another model's piece.
            if ($modelChanged || [...$from, 'quantity' => 0] !== [...$row, 'quantity' => 0]) {
                $changed[self::key($from)] = true;
            }
        }

        foreach ($items as $item) {
            $onOrder[self::key($item->only('size_type', 'name'))][] = $item->quantity;
        }

        $kept = [];
        $complete = true;

        foreach (array_keys($old + $new) as $key) {
            $was = $old[$key] ?? [];
            $now = $new[$key] ?? [];
            $has = $onOrder[$key] ?? [];

            $splitChanged = isset($changed[$key]) && $was !== [] && count($has) > count($was);

            if ($splitChanged || ($was !== $now && $has !== $was)) {
                $kept[] = $key;
                $complete = $complete && ! $splitChanged && array_sum($has) === array_sum($now);
            }
        }

        return [$kept, $complete];
    }

    /**
     * What makes two rows the same: the size, or the name without one.
     *
     * @param  array<string, mixed>  $row
     */
    private static function key(array $row): string
    {
        return $row['size_type'] !== null ? 'size:'.$row['size_type'] : 'name:'.$row['name'];
    }

    /**
     * What changes on a row that stays: the quantity, a custom item's new name,
     * and measurements that came from another model's piece, unless they were
     * typed over.
     *
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @return array<string, mixed>
     */
    private static function rowChanges(ProductionOrderItem $item, array $old, array $new): array
    {
        $changes = [];

        foreach (['quantity', 'name'] as $field) {
            if ($old[$field] !== $new[$field]) {
                $changes[$field] = $new[$field];
            }
        }

        foreach (['length_cm', 'depth_cm'] as $field) {
            if ($old[$field] !== $new[$field] && $item->getAttribute($field) === $old[$field]) {
                $changes[$field] = $new[$field];
            }
        }

        return $changes;
    }

    /**
     * For each row after, the index of the row before it continues: the same
     * catalog piece first (two models can have pieces of one name), then the
     * same size or name.
     *
     * @param  list<array<string, mixed>>  $before
     * @param  list<array<string, mixed>>  $after
     * @return array<int, int|null>
     */
    private static function pair(array $before, array $after): array
    {
        $pairs = array_fill_keys(array_keys($after), null);

        $passes = [
            fn (array $old, array $new): bool => $old['source'] !== null && $old['source'] === $new['source'],
            fn (array $old, array $new): bool => $old['size_type'] === $new['size_type'] && $old['name'] === $new['name'],
        ];

        foreach ($passes as $matches) {
            foreach ($after as $index => $new) {
                foreach ($before as $candidate => $old) {
                    if ($pairs[$index] === null && ! in_array($candidate, $pairs, true) && $matches($old, $new)) {
                        $pairs[$index] = $candidate;
                    }
                }
            }
        }

        return $pairs;
    }

    /**
     * Take the first of the order's rows with this row's size, or its name.
     *
     * @param  Collection<int, ProductionOrderItem>  $free
     * @param  array<string, mixed>  $row
     */
    private static function take(Collection &$free, array $row): ?ProductionOrderItem
    {
        $item = $free->first(fn (ProductionOrderItem $item): bool => self::key($item->only('size_type', 'name')) === self::key($row));

        if ($item !== null) {
            $free = $free->reject(fn (ProductionOrderItem $other): bool => $other->id === $item->id);
        }

        return $item;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{id: int|null, attributes: array<string, mixed>, images: array{}, remove_images: array{}}
     */
    private static function item(?int $id, array $row): array
    {
        unset($row['source']);

        return ['id' => $id, 'attributes' => $row, 'images' => [], 'remove_images' => []];
    }

    /**
     * Put a new row after the one it follows on the line, or first.
     *
     * @param  array<string, array{id: int|null, attributes: array<string, mixed>, images: array{}, remove_images: array{}}>  $items
     * @param  array{id: int|null, attributes: array<string, mixed>, images: array{}, remove_images: array{}}  $item
     * @return array<string, array{id: int|null, attributes: array<string, mixed>, images: array{}, remove_images: array{}}>
     */
    private static function insertAfter(array $items, ?string $previous, string $key, array $item): array
    {
        $at = $previous === null ? 0 : (int) array_search($previous, array_keys($items), true) + 1;

        return [...array_slice($items, 0, $at), $key => $item, ...array_slice($items, $at)];
    }

    /**
     * Photos of models no longer on the line go, new models' photos come.
     *
     * @return array{old: string|null, new: string|null}|null
     */
    private static function syncModelPhotos(ProductionOrder $order, PreformLine $line, PreformLine $before): ?array
    {
        $after = collect(GenerateProductionOrders::modelPhotosOf($line));

        // With another model every copy is up for replacement, one whose
        // original was changed in the catalog since included.
        $had = $line->furniture_model_id !== $before->furniture_model_id
            ? $order->getMedia('images')
                ->map(fn (Media $media): int => (int) $media->getCustomProperty(CopyLinePhotos::MODEL_SOURCE))
                ->filter()
            : collect(GenerateProductionOrders::modelPhotosOf($before))->map(fn (Media $media): int => $media->id);

        return CopyLinePhotos::handle(
            $order,
            $after->reject(fn (Media $media): bool => $had->contains($media->id)),
            array_values($had->diff($after->pluck('id'))->all()),
            CopyLinePhotos::MODEL_SOURCE,
        );
    }
}
