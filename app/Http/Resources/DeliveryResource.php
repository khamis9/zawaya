<?php

namespace App\Http\Resources;

use App\Enums\PermissionName;
use App\Models\Preform;
use App\Support\LineSummary;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One delivery on the schedule. What is still owed is only sent to people who
 * may see preforms or record payments, so a deliveries-only user never sees money.
 *
 * @mixin Preform
 */
class DeliveryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Whoever records the amount collected on delivery needs it too.
        $seesMoney = $request->user()?->canAny([PermissionName::PreformsView->value, PermissionName::CustomerAccountsCreate->value]) === true;

        return [
            'id' => $this->id,
            'number' => $this->number,
            'customer_name' => $this->customer->name,
            'phone' => Phone::present($this->customer->phone),
            'area' => $this->customer->area->name,
            'address' => $this->customer->address,
            'floor' => $this->customer->floor,
            'order_date' => $this->order_date->toDateString(),
            'delivery_date' => $this->delivery_date->toDateString(),
            'lines' => LineSummary::all($this->lines),
            'note' => $this->delivery_note,
            'in_warehouse' => $this->isInWarehouse(),
            'warehouse_received_on' => $this->warehouse_received_on?->toDateString(),
            'remaining' => $this->when($seesMoney, fn (): string => $this->remainingAmount()),
        ];
    }
}
