<?php

namespace App\Http\Resources;

use App\Models\Preform;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Preform
 */
class PreformResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status->value,
            'editable' => $this->isEditable(),
            'customer' => new CustomerResource($this->whenLoaded('customer')),
            'customer_id' => $this->customer_id,
            'seller' => $this->whenLoaded('seller', fn () => ['id' => $this->seller->id, 'name' => $this->seller->name]),
            'seller_id' => $this->seller_id,
            'order_date' => $this->order_date->toDateString(),
            'delivery_date' => $this->delivery_date->toDateString(),
            'notes' => $this->notes,
            'subtotal' => $this->subtotal,
            'discount_type' => $this->discount_type?->value,
            'discount_value' => $this->discount_value,
            'discount_amount' => $this->discount_amount,
            'total' => $this->total,
            'paid' => $this->paidAmount(),
            'remaining' => $this->remainingAmount(),
            // Paid on a cancelled preform and not yet refunded or moved: part
            // of customer accounts, so absent for everyone else.
            'held' => $this->when((bool) $request->user()?->seesCustomerAccounts(), fn () => $this->heldAmount()),
            // Goods received in the warehouse (a stamp the warehouse team sets).
            'warehouse_received_on' => $this->warehouse_received_on?->toDateString(),
            'warehouse_note' => $this->warehouse_note,
            'warehouse_received_by' => $this->whenLoaded('warehouseReceiver', fn () => $this->warehouseReceiver === null ? null : ['id' => $this->warehouseReceiver->id, 'name' => $this->warehouseReceiver->name]),
            'lines' => PreformLineResource::collection($this->whenLoaded('lines')),
            'cancel_reason' => $this->cancel_reason,
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancelled_by' => $this->whenLoaded('canceller', fn () => $this->canceller === null ? null : ['id' => $this->canceller->id, 'name' => $this->canceller->name]),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator === null ? null : ['id' => $this->creator->id, 'name' => $this->creator->name]),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }
}
