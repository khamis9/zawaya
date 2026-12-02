<?php

namespace App\Actions\Warehouse;

use App\Actions\SupplierOrders\ChangeSupplierOrderStatus;
use App\Enums\WarehouseState;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\User;
use App\Support\Notifier;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The warehouse state of one order, a production order or a supplier order
 * linked to a preform: waiting, then arrived (and later delivered to the
 * customer), or delivered directly without entering the warehouse. Undo goes
 * one step back. Every change is logged by hand on the order, with who did it.
 *
 * Locks: the preform first, then (for a supplier order) its supplier, then the
 * order. The rule is checked again on the locked rows, so a double tap or a
 * cancel at the same moment can't slip through.
 *
 * For a supplier order "arrived" is its existing "received": the same status
 * change (ChangeSupplierOrderStatus) sets both, so there is one concept.
 */
class ChangeWarehouseState
{
    public static function arrive(ProductionOrder|SupplierOrder $order, string $date, ?string $note, User $actor): void
    {
        self::within($order, function (ProductionOrder|SupplierOrder $fresh) use ($date, $note, $actor): void {
            self::mustBe($fresh, WarehouseState::Waiting);

            if ($fresh instanceof SupplierOrder) {
                ChangeSupplierOrderStatus::receive($fresh, $date, $actor, $note);
                Notifier::supplierGoodsArrived($fresh, $actor->id);

                return;
            }

            self::move($fresh, WarehouseState::Arrived, 'warehouse_arrived', [
                'warehouse_arrived_on' => $date,
                'warehouse_arrived_by' => $actor->id,
                'warehouse_note' => self::cleanNote($note),
            ], $actor, $date, $note);
        });
    }

    /**
     * Handed to the customer from the warehouse.
     */
    public static function deliver(ProductionOrder|SupplierOrder $order, string $date, ?string $note, User $actor): void
    {
        self::within($order, function (ProductionOrder|SupplierOrder $fresh) use ($date, $note, $actor): void {
            self::mustBe($fresh, WarehouseState::Arrived);
            self::mustNotPrecedeArrival($fresh, $date);

            self::move($fresh, WarehouseState::Delivered, 'warehouse_delivered', [
                'warehouse_delivered_on' => $date,
                'warehouse_delivered_by' => $actor->id,
                'warehouse_note' => self::cleanNote($note) ?? $fresh->warehouse_note,
            ], $actor, $date, $note);
        });
    }

    /**
     * Handed to the customer without ever entering the warehouse.
     */
    public static function deliverDirectly(ProductionOrder|SupplierOrder $order, string $date, ?string $note, User $actor): void
    {
        self::within($order, function (ProductionOrder|SupplierOrder $fresh) use ($date, $note, $actor): void {
            self::mustBe($fresh, WarehouseState::Waiting);

            if ($fresh instanceof SupplierOrder) {
                ChangeSupplierOrderStatus::deliverDirectly($fresh, $date, $actor, $note);

                return;
            }

            self::move($fresh, WarehouseState::DeliveredDirectly, 'delivered_directly', [
                'warehouse_delivered_on' => $date,
                'warehouse_delivered_by' => $actor->id,
                'warehouse_note' => self::cleanNote($note),
            ], $actor, $date, $note);
        });
    }

    /**
     * One step back: delivered to arrived, arrived or delivered directly to waiting.
     */
    public static function undo(ProductionOrder|SupplierOrder $order, User $actor): void
    {
        self::within($order, function (ProductionOrder|SupplierOrder $fresh) use ($actor): void {
            $target = $fresh->warehouse_state->previous();

            if ($target === null) {
                self::refuse();
            }

            $event = match ($fresh->warehouse_state) {
                WarehouseState::Arrived => 'warehouse_arrival_undone',
                WarehouseState::Delivered => 'warehouse_delivery_undone',
                default => 'delivered_directly_undone',
            };

            if ($fresh instanceof SupplierOrder && $target === WarehouseState::Waiting) {
                ChangeSupplierOrderStatus::undoReceipt($fresh);

                return;
            }

            $values = match ($target) {
                WarehouseState::Arrived => ['warehouse_delivered_on' => null, 'warehouse_delivered_by' => null],
                default => [
                    'warehouse_arrived_on' => null,
                    'warehouse_arrived_by' => null,
                    'warehouse_delivered_on' => null,
                    'warehouse_delivered_by' => null,
                    'warehouse_note' => null,
                ],
            };

            if ($fresh instanceof SupplierOrder) {
                unset($values['warehouse_arrived_on'], $values['warehouse_arrived_by']);
            }

            self::move($fresh, $target, $event, $values, $actor, null, null);
        });
    }

    /**
     * Delivering the preform hands over everything that is in the warehouse:
     * each arrived order becomes delivered on that day. Orders still waiting
     * are left as they are. Runs inside the delivery's transaction, with the
     * preform already locked.
     */
    public static function deliverArrived(Preform $preform, string $date, User $actor): int
    {
        $orders = [
            ...ProductionOrder::query()->where('preform_id', $preform->id)->countedForWarehouse()
                ->where('warehouse_state', WarehouseState::Arrived)->lockForUpdate()->get()->all(),
            ...SupplierOrder::query()->where('preform_id', $preform->id)->countedForWarehouse()
                ->where('warehouse_state', WarehouseState::Arrived)->lockForUpdate()->get()->all(),
        ];

        foreach ($orders as $order) {
            self::move($order, WarehouseState::Delivered, 'warehouse_delivered', [
                'warehouse_delivered_on' => $date,
                'warehouse_delivered_by' => $actor->id,
            ], $actor, $date, null);
        }

        return count($orders);
    }

    /**
     * Lock the preform, the supplier and the order, check the order may change
     * at all, then run the change on the fresh rows.
     *
     * @param  Closure(ProductionOrder|SupplierOrder): void  $apply
     */
    private static function within(ProductionOrder|SupplierOrder $order, Closure $apply): void
    {
        DB::transaction(function () use ($order, $apply): void {
            $class = $order::class;
            $preformId = $class::withTrashed()->whereKey($order->id)->value('preform_id');

            if ($preformId === null) {
                self::refuse();
            }

            $preform = Preform::withTrashed()->lockForUpdate()->findOrFail($preformId);

            if ($order instanceof SupplierOrder) {
                Supplier::withTrashed()->lockForUpdate()->findOrFail($class::withTrashed()->whereKey($order->id)->value('supplier_id'));
            }

            /** @var ProductionOrder|SupplierOrder $fresh */
            $fresh = $class::withTrashed()->lockForUpdate()->findOrFail($order->id);
            $fresh->setRelation('preform', $preform);

            if (! $fresh->canChangeWarehouse()) {
                self::refuse();
            }

            $apply($fresh);
        });
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private static function move(ProductionOrder|SupplierOrder $order, WarehouseState $target, string $event, array $values, User $actor, ?string $date, ?string $note): void
    {
        $previous = $order->warehouse_state;
        $old = ['warehouse_state' => $previous->value];
        $new = ['warehouse_state' => $target->value];

        foreach ($values as $column => $value) {
            if (in_array($column, ['warehouse_delivered_on', 'warehouse_arrived_on'], true)) {
                $current = $order->getAttribute($column);
                $old[$column] = $current instanceof Carbon ? $current->toDateString() : null;
                $new[$column] = $value instanceof Carbon ? $value->toDateString() : $value;
            }
        }

        $order->forceFill(['warehouse_state' => $target, ...$values])->saveQuietly();

        $entry = activity($order instanceof SupplierOrder ? 'supplier_orders' : 'production_orders')
            ->performedOn($order)
            ->causedBy($actor)
            ->event($event)
            ->withChanges(['attributes' => $new, 'old' => $old]);

        if (filled($note)) {
            $entry->withProperties(['note' => trim((string) $note)]);
        }

        $entry->log($event);
    }

    private static function mustBe(ProductionOrder|SupplierOrder $order, WarehouseState $state): void
    {
        if ($order->warehouse_state !== $state) {
            self::refuse();
        }
    }

    private static function mustNotPrecedeArrival(ProductionOrder|SupplierOrder $order, string $date): void
    {
        $arrived = $order instanceof SupplierOrder ? $order->received_on : $order->warehouse_arrived_on;

        if ($arrived !== null && $date < $arrived->toDateString()) {
            throw ValidationException::withMessages(['date' => __('warehouse.errors.delivered_before_arrived')]);
        }
    }

    private static function cleanNote(?string $note): ?string
    {
        return filled($note) ? trim((string) $note) : null;
    }

    private static function refuse(): never
    {
        throw ValidationException::withMessages(['date' => __('warehouse.errors.invalid_state_change')]);
    }
}
