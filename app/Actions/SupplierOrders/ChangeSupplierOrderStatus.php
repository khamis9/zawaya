<?php

namespace App\Actions\SupplierOrders;

use App\Enums\SupplierOrderStatus;
use App\Enums\WarehouseState;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The status flow of a supplier order: ordered → received (and back, to correct
 * a mistake) and ordered → cancelled with a reason; and whether it was sent to
 * the supplier. Each change is logged by hand. The supplier row is locked, so a cancellation can't slip in while a
 * payment against the balance is being checked.
 */
class ChangeSupplierOrderStatus
{
    public static function receive(SupplierOrder $order, string $receivedOn, ?User $actor = null, ?string $note = null): SupplierOrder
    {
        return self::change($order, function (SupplierOrder $order) use ($receivedOn, $actor, $note): array {
            if (! $order->canBeReceived()) {
                self::refuse();
            }

            if ($receivedOn < $order->ordered_on->toDateString()) {
                throw ValidationException::withMessages(['received_on' => __('supplier_orders.errors.received_before_ordered')]);
            }

            $order->status = SupplierOrderStatus::Received;
            $order->received_on = Carbon::parse($receivedOn);
            $order->received_by = $actor?->id;
            $order->warehouse_state = WarehouseState::Arrived;
            $order->warehouse_note = filled($note) ? trim((string) $note) : null;

            return ['event' => 'received', 'attributes' => ['status' => 'received', 'received_on' => $receivedOn, 'warehouse_state' => 'arrived'], 'old' => ['status' => 'ordered', 'received_on' => null, 'warehouse_state' => 'waiting'], 'note' => $order->warehouse_note];
        });
    }

    /**
     * The goods went straight from the supplier to the customer, never into
     * the warehouse. The order counts as received on that date.
     */
    public static function deliverDirectly(SupplierOrder $order, string $deliveredOn, User $actor, ?string $note = null): SupplierOrder
    {
        return self::change($order, function (SupplierOrder $order) use ($deliveredOn, $actor, $note): array {
            if (! $order->canBeReceived()) {
                self::refuse();
            }

            if ($deliveredOn < $order->ordered_on->toDateString()) {
                throw ValidationException::withMessages(['delivered_on' => __('supplier_orders.errors.received_before_ordered')]);
            }

            $order->status = SupplierOrderStatus::Received;
            $order->received_on = Carbon::parse($deliveredOn);
            $order->received_by = $actor->id;
            $order->warehouse_state = WarehouseState::DeliveredDirectly;
            $order->warehouse_delivered_on = Carbon::parse($deliveredOn);
            $order->warehouse_delivered_by = $actor->id;
            $order->warehouse_note = filled($note) ? trim((string) $note) : null;

            return ['event' => 'delivered_directly', 'attributes' => ['status' => 'received', 'received_on' => $deliveredOn, 'warehouse_state' => 'delivered_directly'], 'old' => ['status' => 'ordered', 'received_on' => null, 'warehouse_state' => 'waiting'], 'note' => $order->warehouse_note];
        });
    }

    /**
     * Back to ordered. Goods already handed to the customer from the warehouse
     * must first have their delivery undone.
     */
    public static function undoReceipt(SupplierOrder $order): SupplierOrder
    {
        return self::change($order, function (SupplierOrder $order): array {
            if ($order->trashed() || ! $order->isReceived() || $order->warehouse_state === WarehouseState::Delivered) {
                self::refuse();
            }

            $previous = $order->received_on?->toDateString();
            $previousState = $order->warehouse_state->value;
            $order->status = SupplierOrderStatus::Ordered;
            $order->received_on = null;
            $order->received_by = null;
            $order->warehouse_state = WarehouseState::Waiting;
            $order->warehouse_delivered_on = null;
            $order->warehouse_delivered_by = null;
            $order->warehouse_note = null;

            return ['event' => 'receipt_undone', 'attributes' => ['status' => 'ordered', 'received_on' => null, 'warehouse_state' => 'waiting'], 'old' => ['status' => 'received', 'received_on' => $previous, 'warehouse_state' => $previousState]];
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
     * The supplier has been sent the order (again, after a change). Sending says
     * nothing about the goods or the balance. A repeat does nothing.
     */
    public static function markSent(SupplierOrder $order, User $actor): SupplierOrder
    {
        return self::change($order, function (SupplierOrder $order) use ($actor): ?array {
            if ($order->trashed() || $order->isCancelled()) {
                self::refuse();
            }

            if ($order->isSent() && $order->updated_after_sending_at === null) {
                return null;
            }

            $order->sent_at = now();
            $order->sent_by = $actor->id;
            $order->updated_after_sending_at = null;

            return ['event' => 'sent_to_supplier'];
        });
    }

    /**
     * "Not sent yet" again, for a confirmation given by mistake.
     */
    public static function undoSent(SupplierOrder $order): SupplierOrder
    {
        return self::change($order, function (SupplierOrder $order): ?array {
            if ($order->trashed() || $order->isCancelled()) {
                self::refuse();
            }

            if (! $order->isSent()) {
                return null;
            }

            $order->sent_at = null;
            $order->sent_by = null;
            $order->updated_after_sending_at = null;

            return ['event' => 'sending_undone'];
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
     * @param  callable(SupplierOrder): (array{event: string, attributes?: array<string, mixed>, old?: array<string, mixed>, note?: string}|null)  $apply  null when there is nothing to change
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

            if ($result === null) {
                return $fresh;
            }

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
