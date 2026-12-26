<?php

namespace App\Http\Resources;

use App\Models\ProductionOrder;
use App\Models\ProductionOrderItem;
use App\Support\WarehouseStates;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * What the factory may see of a production order. This list is a whitelist:
 * no prices, preform ids, payments or customer phone numbers belong here.
 * ProductionOrderResource adds the showroom's extras on top of it.
 *
 * @mixin ProductionOrder
 */
class FactoryProductionOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $preform = $this->preform;
        $customer = $preform?->customer;

        return [
            'id' => $this->id,
            'status' => $this->status()->value,
            'type' => $this->type->value,
            'model_name' => $this->model_name,
            'color' => $this->color,
            'details' => $this->details,
            'remarks' => $this->remarks,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (ProductionOrderItem $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'size_type' => $item->size_type,
                'length_cm' => $item->length_cm,
                'depth_cm' => $item->depth_cm,
                'side' => $item->side?->value,
                'quantity' => $item->quantity,
                'notes' => $item->notes,
                'images' => $this->images($item),
            ])->all()),
            'images' => $this->whenLoaded('media', fn () => $this->images($this->resource)),
            'preform_number' => $preform?->number,
            'customer_name' => $customer?->name,
            'customer_area' => $customer?->area?->name,
            'customer_address' => $customer?->address,
            'customer_floor' => $customer?->floor,
            'order_date' => $preform?->order_date->toDateString(),
            'delivery_date' => $preform?->delivery_date->toDateString(),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'updated_after_sending_at' => $this->updated_after_sending_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancel_reason' => $this->cancel_reason,
            // Where the goods are: waiting, in the warehouse, delivered. The
            // buttons only show to whoever may press them.
            'warehouse' => [
                'state' => $this->warehouse_state->value,
                'arrived_on' => $this->warehouse_arrived_on?->toDateString(),
                'delivered_on' => $this->warehouse_delivered_on?->toDateString(),
                'can_change' => $request->user() !== null && WarehouseStates::canChange($request->user(), $this->resource) && $this->canChangeWarehouse(),
            ],
        ];
    }

    /**
     * @return list<ImageResource>
     */
    private function images(ProductionOrder|ProductionOrderItem $record): array
    {
        return array_values($record->getMedia('images')
            ->map(fn (Media $media): ImageResource => new ImageResource($media))
            ->all());
    }
}
