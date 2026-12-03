<?php

namespace App\Http\Resources;

use App\Models\Preform;
use App\Models\PreformLine;
use App\Models\SupplierOrderLine;
use App\Support\LineSummary;
use App\Support\Money;
use App\Support\PreformProfit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * A preform's profit page: its totals and each line's. Only ever sent to
 * people with `profits.view`.
 *
 * @mixin Preform
 */
class PreformProfitResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $profit = PreformProfit::for($this->resource);

        return [
            'id' => $this->id,
            'number' => $this->number,
            'customer' => ['id' => $this->customer->id, 'name' => $this->customer->name],
            'seller' => $this->seller->name,
            'order_date' => $this->order_date->toDateString(),
            'status' => $this->status->value,
            'subtotal' => Money::fromCents($profit['subtotal']),
            'discount' => Money::fromCents($profit['discount']),
            'total' => Money::fromCents($profit['sales']),
            'cost' => Money::fromCents($profit['cost']),
            'profit' => Money::fromCents($profit['profit']),
            'percent' => $profit['percent'],
            'missing_cost' => $profit['missing'],
            'lines' => array_map(fn (array $row): array => $this->line($row), $profit['lines']),
            'other_supplier_costs' => $profit['other']['lines'] === [] ? null : [
                'amount' => Money::fromCents($profit['other']['cost']),
                'orders' => $this->otherOrders($profit['other']['lines']),
            ],
        ];
    }

    /**
     * The unlinked supplier lines, one entry per order.
     *
     * @param  list<SupplierOrderLine>  $lines
     * @return list<array{order_id: int, supplier: string|null, amount: string, unpriced: bool}>
     */
    private function otherOrders(array $lines): array
    {
        return array_values(collect($lines)
            ->groupBy('supplier_order_id')
            ->map(fn (Collection $bought): array => [
                'order_id' => $bought->firstOrFail()->supplier_order_id,
                'supplier' => $bought->firstOrFail()->order?->supplier->name,
                'amount' => Money::fromCents((int) $bought->sum(fn (SupplierOrderLine $line): int => Money::toCents($line->line_total))),
                'unpriced' => $bought->contains(fn (SupplierOrderLine $line): bool => $line->unit_price === null),
            ])
            ->all());
    }

    /**
     * @param  array<string, mixed>  $row  from PreformProfit
     * @return array<string, mixed>
     */
    private function line(array $row): array
    {
        /** @var PreformLine $line */
        $line = $row['line'];
        $money = fn (?int $cents): ?string => $cents === null ? null : Money::fromCents($cents);

        return [
            'id' => $line->id,
            'summary' => LineSummary::of($line),
            'source' => $line->source->value,
            'sale' => $money($row['sale']),
            'discount_share' => $money($row['discount_share']),
            'net' => $money($row['net']),
            'has_own_cost' => $row['has_own_cost'],
            'own_cost' => $money($row['own_cost']),
            'cost_source' => $row['has_own_cost'] ? $line->cost_source?->value : null,
            'cost_incomplete' => $row['has_own_cost'] && $line->cost_incomplete,
            'own_cost_missing' => $row['own_cost_missing'],
            'cost_stale' => $row['cost_stale'],
            'is_custom' => $line->isCustom(),
            'has_supplier_cost' => $row['has_supplier_cost'],
            'supplier_cost' => $money($row['supplier_cost']),
            'supplier_cost_missing' => $row['supplier_cost_missing'],
            'supplier_orders' => array_map(fn (SupplierOrderLine $bought): array => [
                'line_id' => $bought->id,
                'order_id' => $bought->supplier_order_id,
                'supplier' => $bought->order?->supplier->name,
                'amount' => $bought->line_total,
                'unpriced' => $bought->unit_price === null,
            ], $row['supplier_lines']),
            'cost' => $money($row['cost']),
            'profit' => $money($row['profit']),
            'percent' => $row['percent'],
        ];
    }
}
