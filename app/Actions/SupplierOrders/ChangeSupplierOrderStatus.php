<?php

namespace App\Actions\SupplierOrders;

use App\Enums\SupplierOrderStatus;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The status flow of a supplier order: ordered → received (and back, to correct
 * a mistake) and ordered → cancelled with a reason. Each change is logged by
 * hand. The supplier row is locked, so a cancellation can't slip in while a
 * payment against the balance is being checked.
 */
class ChangeSupplierOrderStatus
{
    public static function receive(SupplierOrder $order, string $receivedOn): SupplierOrder
    {
        return self::change($order, function (SupplierOrder $order) use ($receivedOn): array {
            if (! $order->canBeReceived()) {
                self::refuse();
            }

            if ($receivedOn < $order->ordered_on->toDateString()) {
                throw ValidationException::withMessages(['received_on' => __('supplier_orders.errors.received_before_ordered')]);
            }

            $order->status = SupplierOrderStatus::Received;
            $order->received_on = Carbon::parse($receivedOn);

            return ['event' => 'received', 'attributes' => ['status' => 'received', 'received_on' => $receivedOn], 'old' => ['status' => 'ordered', 'received_on' => null]];
        });
    }

    public static function undoReceipt(SupplierOrder $order): SupplierOrder
    {
        return self::change($order, function (SupplierOrder $order): array {
            if ($order->trashed() || ! $order->isReceived()) {
                self::refuse();
            }

            $previous = $order->received_on?->toDateString();
            $order->status = SupplierOrderStatus::Ordered;
            $order->received_on = null;

            return ['event' => 'receipt_undone', 'attributes' => ['status' => 'ordered', 'received_on' => null], 'old' => ['status' => 'received', 'received_on' => $previous]];
        });
    }

    public static function cancel(SupplierOrder $order, string $reason, User $actor): SupplierOrder
    {
        return self::change($order, function (SupplierOrder $order) use ($reason, $actor): array {
            if (! $order->canBeCancelled()) {
                self::refuse();
            }

            $order->status = SupplierOrderStatus::Cancelled;
            $order->cancelled_at = now();
            $order->cancelled_by = $actor->id;
            $order->cancel_reason = $reason;

            return ['event' => 'cancelled', 'attributes' => ['status' => 'cancelled'], 'old' => ['status' => 'ordered'], 'note' => $reason];
        });
    }

    /**
     * Delete hides an order entered by mistake (restorable); one already
     * received is a real purchase and can't be deleted. Deleted orders stop
     * counting towards what we owe.
     */
    public static function delete(SupplierOrder $order): SupplierOrder
    {
        return self::change($order, function (SupplierOrder $order): array {
            if (! $order->canBeDeleted()) {
                self::refuse();
            }

            $order->delete();

            return ['event' => 'removed'];
        });
    }

    public static function restore(SupplierOrder $order): SupplierOrder
    {
        return self::change($order, function (SupplierOrder $order): array {
            if (! $order->trashed()) {
                self::refuse();
            }

            $order->restore();

            return ['event' => 'restored'];
        });
    }

    /**
     * @param  callable(SupplierOrder): array{event: string, attributes?: array<string, mixed>, old?: array<string, mixed>, note?: string}  $apply
     */
    private static function change(SupplierOrder $order, callable $apply): SupplierOrder
    {
        return DB::transaction(function () use ($order, $apply): SupplierOrder {
            // The supplier as stored now, not as loaded: an edit may have
            // moved the order to another supplier since.
            $supplierId = SupplierOrder::withTrashed()->whereKey($order->id)->value('supplier_id');
            Supplier::withTrashed()->lockForUpdate()->findOrFail($supplierId);

            /** @var SupplierOrder $fresh */
            $fresh = SupplierOrder::withTrashed()->lockForUpdate()->findOrFail($order->id);
            $fresh->disableLogging();

            $result = $apply($fresh);

            $fresh->saveQuietly();

            $entry = activity('supplier_orders')->performedOn($fresh)->event($result['event']);

            if (isset($result['attributes'])) {
                $entry->withChanges(['attributes' => $result['attributes'], 'old' => $result['old'] ?? []]);
            }

            if (isset($result['note'])) {
                $entry->withProperties(['note' => $result['note']]);
            }

            $entry->log($result['event']);

            return $fresh;
        });
    }

    private static function refuse(): never
    {
        throw ValidationException::withMessages(['status' => __('supplier_orders.errors.invalid_status_change')]);
    }
}
