<?php

namespace App\Actions\Warehouse;

use App\Models\Preform;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Record that the goods for a preform have arrived in the warehouse (a date
 * and an optional note), change that record, or undo it. Each change is
 * logged by hand with who did it. Only a preform waiting for its delivery
 * (active) can receive goods; undoing is possible on any live preform.
 */
class ReceiveInWarehouse
{
    public static function handle(Preform $preform, string $receivedOn, ?string $note, User $actor): Preform
    {
        return DB::transaction(function () use ($preform, $receivedOn, $note, $actor): Preform {
            /** @var Preform $fresh */
            $fresh = Preform::withTrashed()->lockForUpdate()->findOrFail($preform->id);

            if (! $fresh->acceptsWarehouseReceipt()) {
                throw ValidationException::withMessages(['received_on' => __('warehouse.errors.not_receivable')]);
            }

            if ($receivedOn < $fresh->order_date->toDateString()) {
                throw ValidationException::withMessages(['received_on' => __('warehouse.errors.received_before_ordered')]);
            }

            $previous = $fresh->warehouse_received_on?->toDateString();
            $note = filled($note) ? trim((string) $note) : null;

            $fresh->forceFill([
                'warehouse_received_on' => $receivedOn,
                'warehouse_note' => $note,
                'warehouse_received_by' => $actor->id,
            ])->saveQuietly();

            $event = $previous === null ? 'warehouse_received' : 'warehouse_receipt_updated';

            activity('preforms')
                ->performedOn($fresh)
                ->event($event)
                ->withChanges(['attributes' => ['warehouse_received_on' => $receivedOn], 'old' => ['warehouse_received_on' => $previous]])
                ->withProperties(['note' => $note])
                ->log($event);

            return $fresh;
        });
    }

    /**
     * The goods hadn't arrived after all: back to "not received yet".
     */
    public static function undo(Preform $preform, User $actor): Preform
    {
        return DB::transaction(function () use ($preform, $actor): Preform {
            /** @var Preform $fresh */
            $fresh = Preform::withTrashed()->lockForUpdate()->findOrFail($preform->id);

            if ($fresh->trashed() || ! $fresh->isInWarehouse()) {
                throw ValidationException::withMessages(['received_on' => __('warehouse.errors.not_in_warehouse')]);
            }

            $previous = $fresh->warehouse_received_on?->toDateString();

            $fresh->forceFill([
                'warehouse_received_on' => null,
                'warehouse_note' => null,
                'warehouse_received_by' => null,
            ])->saveQuietly();

            activity('preforms')
                ->performedOn($fresh)
                ->event('warehouse_receipt_undone')
                ->withChanges(['attributes' => ['warehouse_received_on' => null], 'old' => ['warehouse_received_on' => $previous]])
                ->causedBy($actor)
                ->log('warehouse_receipt_undone');

            return $fresh;
        });
    }
}
