<?php

namespace App\Http\Resources;

use App\Enums\PermissionName;
use App\Models\ProductionOrder;
use App\Models\SupplierOrder;
use App\Models\SupplierOrderLine;
use App\Models\WarehouseEntry;
use App\Support\WarehouseStates;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One order on the warehouse list (form 07): which customer and preform it is
 * for, what it is, and where its goods are. A whitelist: names, the order's
 * description and dates, never prices, payments or phone numbers, because the
 * factory may look at the warehouse too (and never gets supplier orders).
 *
 * @mixin WarehouseEntry
 */
class WarehouseOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $preform = $this->preform;
        $order = $this->order;
        $factoryView = (bool) $user?->seesFactoryViewOnly();
        $isSupplier = $this->kind === WarehouseEntry::SUPPLIER;

        return [
            'key' => $this->row_key,
            // The order's own id (a production order's or a supplier order's, see `kind`).
            'id' => $this->order_id,
            'kind' => $this->kind,
            'order_id' => $this->order_id,
            'label' => match (true) {
                $order instanceof SupplierOrder => $order->supplier->name,
                $order instanceof ProductionOrder => $order->model_name,
                default => null,
            },
            'items' => $order instanceof SupplierOrder
                ? $order->lines->map(fn (SupplierOrderLine $line): string => $line->summary())->values()->all()
                : [],
            'state' => $this->state->value,
            'arrived_on' => $this->arrived_on,
            'delivered_on' => $this->delivered_on,
            'arrived_by' => $order instanceof SupplierOrder ? $order->receiver?->name : $order?->warehouseArrivedBy?->name,
            'delivered_by' => $order?->warehouseDeliveredBy?->name,
            'note' => $order?->warehouse_note,
            // The factory view gets no link to the preform: it has no page for it.
            'preform_id' => $factoryView ? null : $preform->id,
            'preform_number' => $preform->number,
            'customer_name' => $preform->customer->name,
            'area' => $preform->customer->area->name,
            'delivery_date' => $preform->delivery_date->toDateString(),
            'ready' => $this->preform_ready && $this->state->value === 'arrived',
            'progress' => ['complete' => $this->warehouse_complete, 'total' => $this->warehouse_total],
            // Waiting past its delivery date, or sitting in the warehouse past it.
            'overdue' => $preform->delivery_date->lt(today()),
            'can_open_order' => (bool) $user?->can($isSupplier ? PermissionName::SupplierOrdersView->value : PermissionName::ProductionOrdersView->value),
            'can_change' => $user !== null && $order !== null && WarehouseStates::canChange($user, $order) && $order->setRelation('preform', $preform)->canChangeWarehouse(),
        ];
    }
}
