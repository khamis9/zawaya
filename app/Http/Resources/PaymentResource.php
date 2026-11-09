<?php

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'amount' => $this->amount,
            'method' => $this->method->value,
            'paid_on' => $this->paid_on->toDateString(),
            'received_by' => $this->whenLoaded('receiver', fn () => $this->receiver === null ? null : ['id' => $this->receiver->id, 'name' => $this->receiver->name]),
            'note' => $this->note,
        ];
    }
}
