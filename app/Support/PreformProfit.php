<?php

namespace App\Support;

use App\Enums\LineSource;
use App\Models\Preform;
use App\Models\PreformLine;
use App\Models\SupplierOrder;
use App\Models\SupplierOrderLine;

/**
 * One preform's profit line by line, in integer cents. PreformProfits works
 * out the same totals in SQL for the list; keep the two in step.
 *
 * Cost of a line: its own cost (typed or from the catalog) when the factory
 * makes all or part of it, plus what the supplier order lines linked to it add
 * up to, whatever its source (it may have changed after ordering). A cost that
 * isn't known counts as nothing and the line is marked as missing it.
 *
 * Supplier orders for the preform may also hold lines linked to none of its
 * lines. They are the preform's "other supplier costs": taken off its profit,
 * not spread over the lines and with no share of the discount.
 *
 * The preform's discount is shared between the lines by their totals; the
 * last line takes what rounding leaves, so the lines add up to the total.
 */
class PreformProfit
{
    /**
     * @return array{
     *     lines: list<array<string, mixed>>,
     *     other: array{cost: int, missing: bool, lines: list<SupplierOrderLine>},
     *     subtotal: int, discount: int, sales: int, cost: int, profit: int, percent: float|null, missing: bool
     * } amounts in cents
     */
    public static function for(Preform $preform): array
    {
        $preform->loadMissing(['lines.pieces', 'lines.supplierOrderLines.order.supplier']);

        $subtotal = Money::toCents($preform->subtotal);
        $total = Money::toCents($preform->total);
        $discount = $subtotal - $total;
        $shared = 0;
        $last = $preform->lines->count() - 1;
        $lines = [];
        $cost = 0;
        $missing = false;

        foreach ($preform->lines->values() as $index => $line) {
            $sale = Money::toCents($line->line_total);
            $share = $index === $last
                ? $discount - $shared
                : min($discount - $shared, $subtotal === 0 ? 0 : intdiv($discount * $sale * 2 + $subtotal, $subtotal * 2));
            $shared += $share;

            $row = self::line($line, $sale, $share);
            $cost += $row['cost'];
            $missing = $missing || $row['own_cost_missing'] || $row['supplier_cost_missing'];
            $lines[] = $row;
        }

        $other = self::other($preform);
        $cost += $other['cost'];
        $missing = $missing || $other['missing'];

        return [
            'lines' => $lines,
            'other' => $other,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'sales' => $total,
            'cost' => $cost,
            'profit' => $total - $cost,
            'percent' => self::percent($total - $cost, $total),
            'missing' => $missing,
        ];
    }

    /**
     * Profit as a percentage of the sale, to one decimal; nothing on a sale of $0.
     */
    public static function percent(int $profit, int $sales): ?float
    {
        return $sales === 0 ? null : round($profit * 100 / $sales, 1);
    }

    /**
     * @return array{cost: int, missing: bool, lines: list<SupplierOrderLine>}
     */
    private static function other(Preform $preform): array
    {
        $unlinked = SupplierOrderLine::query()
            ->whereNull('preform_line_id')
            ->whereIn('supplier_order_id', SupplierOrder::query()->counted()->where('preform_id', $preform->id)->select('id'))
            ->with('order.supplier')
            ->orderBy('supplier_order_id')
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        return [
            'cost' => (int) $unlinked->sum(fn (SupplierOrderLine $bought): int => Money::toCents($bought->line_total)),
            'missing' => $unlinked->contains(fn (SupplierOrderLine $bought): bool => $bought->unit_price === null),
            'lines' => array_values($unlinked->all()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function line(PreformLine $line, int $sale, int $share): array
    {
        $hasOwn = $line->source !== LineSource::Supplier;
        $needsSupplier = $line->source !== LineSource::Factory;

        // Orders that count: not cancelled and not deleted (a deleted one doesn't load).
        $bought = $line->supplierOrderLines->filter(fn (SupplierOrderLine $bought): bool => $bought->order !== null && ! $bought->order->isCancelled())->values();
        $hasSupplier = $needsSupplier || $bought->isNotEmpty();

        $own = $hasOwn && $line->cost_total !== null ? Money::toCents($line->cost_total) : null;
        $supplier = $bought->sum(fn (SupplierOrderLine $bought): int => Money::toCents($bought->line_total));
        $cost = ($own ?? 0) + $supplier;
        $net = $sale - $share;

        return [
            'line' => $line,
            'sale' => $sale,
            'discount_share' => $share,
            'net' => $net,
            'has_own_cost' => $hasOwn,
            'own_cost' => $own,
            'own_cost_missing' => $hasOwn && ($own === null || $line->cost_incomplete),
            'cost_stale' => $hasOwn && $line->costIsStale(),
            'has_supplier_cost' => $hasSupplier,
            'supplier_cost' => $hasSupplier ? $supplier : null,
            'supplier_cost_missing' => ($needsSupplier && $bought->isEmpty()) || $bought->contains(fn (SupplierOrderLine $bought): bool => $bought->unit_price === null),
            'supplier_lines' => $bought->all(),
            'cost' => $cost,
            'profit' => $net - $cost,
            'percent' => self::percent($net - $cost, $net),
        ];
    }
}
