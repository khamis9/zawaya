<?php

namespace App\Http\Resources;

use App\Models\Preform;
use App\Support\LineSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One customer order on the warehouse list (form 07). A whitelist: name, what
 * was ordered and the dates, never prices, payments or phone numbers, because
 * the factory may look at the warehouse too.
 *
 * @mixin Preform
 */
class WarehouseOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'customer_name' => $this->customer->name,
            'area' => $this->customer->area->name,
            'order_date' => $this->order_date->toDateString(),
            'delivery_date' => $this->delivery_date->toDateString(),
            'lines' => LineSummary::all($this->lines),
            'in_warehouse' => $this->isInWarehouse(),
            'received_on' => $this->warehouse_received_on?->toDateString(),
            'received_by' => $this->whenLoaded('warehouseReceiver', fn () => $this->warehouseReceiver?->name),
            'note' => $this->warehouse_note,
            // Waiting past its delivery date, or sitting in the warehouse past it.
            'overdue' => $this->delivery_date->lt(today()),
        ];
    }
}
