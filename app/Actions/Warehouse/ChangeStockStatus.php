<?php

namespace App\Actions\Warehouse;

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
    public static function handle(StockItem $item, StockStatus $target, string $date, ?int $preformId, ?string $note): StockItem
    {
        return DB::transaction(function () use ($item, $target, $date, $preformId, $note): StockItem {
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
}
