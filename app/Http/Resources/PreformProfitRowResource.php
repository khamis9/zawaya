<?php

namespace App\Http\Resources;

use App\Models\Preform;
use App\Support\Money;
use App\Support\PreformProfit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the profits list, from PreformProfits::table(). Only ever sent to
 * people with `profits.view`.
 *
 * @mixin Preform
 */
class PreformProfitRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $sales = Money::toCents($this->total);
        $cost = Money::toCents((string) $this->resource->getAttribute('profit_cost'));

        return [
            'id' => $this->id,
            'number' => $this->number,
            'customer' => ['id' => $this->customer->id, 'name' => $this->customer->name],
            'seller' => $this->seller->name,
            'order_date' => $this->order_date->toDateString(),
            'status' => $this->status->value,
            'total' => Money::fromCents($sales),
            'cost' => Money::fromCents($cost),
            'profit' => Money::fromCents($sales - $cost),
            'percent' => PreformProfit::percent($sales - $cost, $sales),
            'missing_cost' => (bool) $this->resource->getAttribute('cost_missing'),
        ];
    }
}
