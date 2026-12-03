<?php

namespace App\Http\Resources;

use App\Models\SupplierOrder;
use App\Models\SupplierOrderLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What the preform page shows about goods ordered from outside suppliers: what,
 * from whom, the status and the dates, so sales knows when it arrives. A
 * whitelist: no prices, voucher number or notes, whoever the viewer is.
 *
 * @mixin SupplierOrder
 */
class PreformSupplierOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->displayNumber(),
            'supplier' => $this->supplier->name,
            'status' => $this->status->value,
            'ordered_on' => $this->ordered_on->toDateString(),
            'expected_on' => $this->expected_on?->toDateString(),
            'received_on' => $this->received_on?->toDateString(),
            'warehouse_state' => $this->warehouse_state->value,
            'sent_on' => $this->sent_at?->toDateString(),
            'items' => $this->lines->map(fn (SupplierOrderLine $line): string => $line->summary())->values()->all(),
        ];
    }
}
