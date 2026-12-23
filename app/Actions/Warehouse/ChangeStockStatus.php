<?php

namespace App\Actions\Warehouse;

use App\Actions\Media\SyncPhoto;
use App\Enums\DisplayStatus;
use App\Enums\PreformStatus;
use App\Enums\StockStatus;
use App\Models\Preform;
use App\Models\StockItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sell stock (optionally recording which preform it went to), take it out of
 * stock, or put it back. Each change is logged by hand with its date and note.
 * Moving between "sold" and "removed" goes back through "in stock" first.
 */
class ChangeStockStatus
{
    public static function handle(StockItem $item, StockStatus $target, string $date, ?int $preformId, ?string $note, ?int $quantity = null): StockItem
    {
        return DB::transaction(function () use ($item, $target, $date, $preformId, $note, $quantity): StockItem {
            /** @var StockItem $fresh */
            $fresh = StockItem::withTrashed()->lockForUpdate()->findOrFail($item->id);

            if ($fresh->trashed() || ($target === StockStatus::InStock) === ($fresh->status === StockStatus::InStock)) {
                throw ValidationException::withMessages(['status' => __('warehouse.stock.errors.invalid_status_change')]);
            }

            // Stock that came from the floor can't be back in stock while its display item is on display again.
            if ($target === StockStatus::InStock && $fresh->showroomDisplayItem?->status === DisplayStatus::OnDisplay) {
                throw ValidationException::withMessages(['status' => __('warehouse.stock.errors.on_display')]);
            }

            if ($target !== StockStatus::InStock && $date < $fresh->stocked_on->toDateString()) {
                throw ValidationException::withMessages(['date' => __('warehouse.stock.errors.before_received')]);
            }

            $preform = null;

            if ($target === StockStatus::Sold && $preformId !== null) {
                $preform = Preform::query()->where('status', '!=', PreformStatus::Cancelled)->find($preformId);

                if ($preform === null) {
                    throw ValidationException::withMessages(['preform_id' => __('warehouse.stock.errors.preform_unavailable')]);
                }
            }

            // How many go: missing means all of them. Putting back is always the whole record.
            $moved = $target === StockStatus::InStock ? $fresh->quantity : ($quantity ?? $fresh->quantity);

            if ($moved < 1 || $moved > $fresh->quantity) {
                throw ValidationException::withMessages(['quantity' => __('warehouse.stock.errors.quantity_unavailable', ['max' => $fresh->quantity])]);
            }

            // Part of it: a copy with that quantity takes the new status, the original keeps the rest.
            if ($moved < $fresh->quantity) {
                $fresh = self::splitOff($fresh, $moved);
            }

            $old = ['status' => $fresh->status->value, 'status_changed_on' => $fresh->status_changed_on?->toDateString(), 'preform_id' => $fresh->sold_preform_id];

            $fresh->disableLogging();
            $fresh->status = $target;
            $fresh->status_changed_on = $target === StockStatus::InStock ? null : Carbon::parse($date);
            $fresh->sold_preform_id = $preform?->id;
            $fresh->status_note = $target === StockStatus::InStock ? null : (filled($note) ? trim((string) $note) : null);
            $fresh->save();

            activity('stock')
                ->performedOn($fresh)
                ->event('status_changed')
                ->withChanges([
                    'attributes' => ['status' => $target->value, 'status_changed_on' => $fresh->status_changed_on?->toDateString(), 'preform_id' => $preform?->id],
                    'old' => $old,
                ])
                ->withProperties(['note' => $fresh->status_note])
                ->log('status_changed');

            return $fresh;
        });
    }

    /**
     * A copy of the stock (every field, its pieces and photos, not the link to a
     * display item) with the given quantity, taken from this record, which keeps
     * the rest. Both are logged.
     */
    private static function splitOff(StockItem $item, int $quantity): StockItem
    {
        $item->loadMissing('pieces');

        $part = $item->replicate(['showroom_display_item_id']);
        $part->quantity = $quantity;
        $part->created_by = $item->created_by;
        $part->disableLogging();
        $part->save();
        $part->enableLogging();

        $part->pieces()->createMany($item->pieces->map(fn ($piece): array => $piece->only(['furniture_model_piece_id', 'name', 'size_type', 'side', 'quantity', 'length_cm', 'depth_cm', 'position']))->all());

        SyncPhoto::allowLargeImages();

        foreach ($item->getMedia('images') as $photo) {
            $photo->copy($part, 'images');
        }

        $before = $item->quantity;

        $item->disableLogging();
        $item->forceFill(['quantity' => $before - $quantity])->save();
        $item->enableLogging();

        activity('stock')
            ->performedOn($item)
            ->event('split_off')
            ->withChanges(['attributes' => ['quantity' => $item->quantity], 'old' => ['quantity' => $before]])
            ->log('split_off');

        activity('stock')
            ->performedOn($part)
            ->event('split_from')
            ->withChanges(['attributes' => ['quantity' => $quantity], 'old' => ['quantity' => null]])
            ->log('split_from');

        return $part;
    }
}
