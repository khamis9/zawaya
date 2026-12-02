<?php

namespace App\Http\Resources;

use App\Models\Customer;
use App\Support\Money;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the customer accounts list: a customer with the figures from
 * CustomerBalances::query().
 *
 * @mixin Customer
 */
class CustomerAccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => Phone::present($this->phone),
            'area' => $this->whenLoaded('area', fn () => $this->area->name),
            'type' => $this->type->value,
            'archived' => $this->deleted_at !== null,
            'ordered' => Money::fromCents(Money::toCents((string) $this->getAttribute('ordered_total'))),
            'paid' => Money::fromCents(Money::toCents((string) $this->getAttribute('paid_total'))),
            'remaining' => Money::fromCents(Money::toCents((string) $this->getAttribute('remaining_total'))),
            'held' => Money::fromCents(Money::toCents((string) $this->getAttribute('held_total'))),
            'last_payment_on' => $this->getAttribute('last_payment_on') === null ? null : substr((string) $this->getAttribute('last_payment_on'), 0, 10),
            'next_payment_on' => $this->getAttribute('next_payment_on') === null ? null : substr((string) $this->getAttribute('next_payment_on'), 0, 10),
        ];
    }
}
