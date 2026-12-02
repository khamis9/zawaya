<?php

namespace App\Http\Resources;

use App\Models\ProductionOrder;
use App\Support\LineScope;
use App\Support\Phone;
use Illuminate\Http\Request;

/**
 * A production order as the showroom sees it.
 *
 * @mixin ProductionOrder
 */
class ProductionOrderResource extends FactoryProductionOrderResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'editable' => $this->isEditable(),
            // For the showroom only: the factory resource never carries it.
            'review' => $this->needsReview() ? [
                'flagged_at' => $this->review_flagged_at?->toIso8601String(),
                'changes' => $this->line === null ? [] : LineScope::diff($this->review_baseline, LineScope::of($this->line), ignorePhotos: $this->sent_at === null),
            ] : null,
            'warehouse_note' => $this->warehouse_note,
            'warehouse_arrived_by' => $this->whenLoaded('warehouseArrivedBy', fn () => $this->warehouseArrivedBy?->name),
            'warehouse_delivered_by' => $this->whenLoaded('warehouseDeliveredBy', fn () => $this->warehouseDeliveredBy?->name),
            'preform_id' => $this->preform_id,
            'preform_line_id' => $this->preform_line_id,
            'customer_id' => $this->preform?->customer_id,
            'customer_phone' => Phone::present($this->preform?->customer->phone),
            'sent_by' => $this->whenLoaded('sender', fn () => $this->sender === null ? null : ['id' => $this->sender->id, 'name' => $this->sender->name]),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator === null ? null : ['id' => $this->creator->id, 'name' => $this->creator->name]),
            'created_at' => $this->created_at?->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }
}
