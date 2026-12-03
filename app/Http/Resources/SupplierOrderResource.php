<?php

namespace App\Http\Resources;

use App\Enums\WarehouseState;
use App\Models\SupplierOrder;
use App\Models\SupplierOrderLine;
use App\Support\WarehouseStates;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * A supplier order with its prices. Only sent to people with supplier_orders.view;
 * sales sees PreformSupplierOrderResource (status and dates, no money).
 *
 * @mixin SupplierOrder
 */
class SupplierOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->displayNumber(),
            'supplier' => $this->whenLoaded('supplier', fn () => ['id' => $this->supplier->id, 'name' => $this->supplier->name]),
            'supplier_id' => $this->supplier_id,
            'customer' => $this->whenLoaded('customer', fn () => $this->customer === null ? null : (new CustomerResource($this->customer))->resolve($request)),
            'customer_id' => $this->customer_id,
            'preform' => $this->whenLoaded('preform', fn () => $this->preform === null ? null : ['id' => $this->preform->id, 'number' => $this->preform->number, 'customer_id' => $this->preform->customer_id]),
            'preform_id' => $this->preform_id,
            'ordered_on' => $this->ordered_on->toDateString(),
            'expected_on' => $this->expected_on?->toDateString(),
            'received_on' => $this->received_on?->toDateString(),
            'receipt_date' => $this->receiptDate()?->toDateString(),
            'voucher_number' => $this->voucher_number,
            'notes' => $this->notes,
            'total' => $this->total,
            'status' => $this->status->value,
            'sent_at' => $this->sent_at?->toIso8601String(),
            'sent_by' => $this->whenLoaded('sender', fn () => $this->sender === null ? null : ['id' => $this->sender->id, 'name' => $this->sender->name]),
            'updated_after_sending_at' => $this->updated_after_sending_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancel_reason' => $this->cancel_reason,
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn (SupplierOrderLine $line): array => [
                'id' => $line->id,
                'description' => $line->description,
                'details' => $line->details,
                'quantity' => $line->quantity,
                'unit_price' => $line->unit_price,
                'line_total' => $line->line_total,
                'preform_line_id' => $line->preform_line_id,
                'supplier_item_id' => $line->supplier_item_id,
                'supplier_item' => $line->relationLoaded('supplierItem') && $line->supplierItem !== null
                    ? ['id' => $line->supplierItem->id, 'name' => $line->supplierItem->name]
                    : null,
                'images' => $line->relationLoaded('media')
                    ? $line->getMedia('images')->map(fn (Media $media): array => (new ImageResource($media))->resolve($request))->values()->all()
                    : [],
            ])->values()->all()),
            'details' => $this->whenLoaded('lines', fn () => $this->detailsSummary()),
            'editable' => $this->isEditable(),
            'can_receive' => $this->canBeReceived(),
            'can_cancel' => $this->canBeCancelled(),
            'can_undo_receipt' => ! $this->trashed() && $this->isReceived() && $this->warehouse_state !== WarehouseState::Delivered,
            'warehouse' => [
                'state' => $this->warehouse_state->value,
                'arrived_on' => $this->preform_id !== null && in_array($this->warehouse_state->value, ['arrived', 'delivered'], true) ? $this->received_on?->toDateString() : null,
                'delivered_on' => $this->warehouse_delivered_on?->toDateString(),
                'note' => $this->warehouse_note,
                'can_change' => $request->user() !== null && WarehouseStates::canChange($request->user(), $this->resource) && $this->canChangeWarehouse(),
            ],
            'can_delete' => $this->canBeDeleted(),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator === null ? null : ['id' => $this->creator->id, 'name' => $this->creator->name]),
            'created_at' => $this->created_at?->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }
}
