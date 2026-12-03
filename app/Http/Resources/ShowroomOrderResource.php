<?php

namespace App\Http\Resources;

use App\Models\Preform;
use App\Models\PreformLine;
use App\Support\LineDestinations;
use App\Support\LineSummary;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the showroom orders log. No money: the log is about what has to
 * be ready, and when.
 *
 * @mixin Preform
 */
class ShowroomOrderResource extends JsonResource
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
            'customer_name' => $this->customer->name,
            'phone' => Phone::present($this->customer->phone),
            'area' => $this->customer->area->name,
            'order_date' => $this->order_date->toDateString(),
            'delivery_date' => $this->delivery_date->toDateString(),
            'lines' => LineSummary::all($this->lines),
            // Where each line went, indexed like `lines`: the factory and/or suppliers.
            'destinations' => $this->lines->map(fn (PreformLine $line): array => LineDestinations::of($line))->values()->all(),
        ];
    }
}
