<?php

namespace App\Http\Resources;

use App\Models\SupplierPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SupplierPayment
 */
class SupplierPaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'amount' => $this->amount,
            'method' => $this->method->value,
            'method_note' => $this->method_note,
            'paid_on' => $this->paid_on->toDateString(),
            'note' => $this->note,
            'is_advance' => $this->is_advance,
            'paid_by' => $this->whenLoaded('payer', fn () => $this->payer === null ? null : ['id' => $this->payer->id, 'name' => $this->payer->name]),
            'voided_at' => $this->voided_at?->toIso8601String(),
            'voided_by' => $this->whenLoaded('voider', fn () => $this->voider === null ? null : ['id' => $this->voider->id, 'name' => $this->voider->name]),
            'void_reason' => $this->void_reason,
        ];
    }
}
