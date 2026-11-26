<?php

namespace App\Actions\SupplierOrders;

use App\Enums\SupplierOrderStatus;
use App\Models\Preform;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\SupplierOrderLine;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Create or update a supplier order with its lines. Every figure is worked out
 * here in integer cents (a line is quantity × unit price, the total is the sum
 * of the lines); what the browser sends as totals is never used. The supplier
 * row is locked so the balance can't move under a payment being checked.
 *
 * An update is one activity entry: the changed fields plus a `lines` map
 * (line id → snapshot, null when added or removed).
 */
class SaveSupplierOrder
{
    /** The largest amount that fits decimal(12,2). */
    public const int MAX_CENTS = 999_999_999_999;

    /**
     * @param  array{supplier_id: int, customer_id: int|null, preform_id: int|null, ordered_on: string, expected_on: string|null, voucher_number: string|null, notes: string|null}  $attributes
     * @param  list<array{id: int|null, description: string, quantity: int, unit_price: string}>  $lines
     */
    public static function handle(?SupplierOrder $order, array $attributes, array $lines, User $actor): SupplierOrder
    {
        return DB::transaction(function () use ($order, $attributes, $lines, $actor): SupplierOrder {
            $isNew = $order === null;

            // A preform brings its customer with it. It is locked first, before
            // any supplier or order, so a change of its customer can't slip in
            // between (that change locks the preform, then its orders).
            if ($attributes['preform_id'] !== null) {
                $attributes['customer_id'] = Preform::withTrashed()->lockForUpdate()->findOrFail($attributes['preform_id'])->customer_id;
            }

            // Both balances change when an order moves to another supplier:
            // lock the old and the new one, in id order, before the order.
            $supplierIds = collect([
                $attributes['supplier_id'],
                $isNew ? null : SupplierOrder::withTrashed()->whereKey($order->id)->value('supplier_id'),
            ])->filter()->unique()->sort()->values();

            foreach ($supplierIds as $supplierId) {
                Supplier::withTrashed()->lockForUpdate()->findOrFail($supplierId);
            }

            $order = $isNew ? new SupplierOrder : SupplierOrder::withTrashed()->lockForUpdate()->findOrFail($order->id);

            // Received or cancelled meanwhile: no longer editable.
            if (! $isNew && ! $order->isEditable()) {
                throw ValidationException::withMessages(['supplier_id' => __('supplier_orders.errors.read_only')]);
            }
            $before = $isNew ? [] : SupplierOrder::extractChanges($order);
            $linesBefore = $isNew ? [] : self::snapshots($order);

            $prepared = self::prepare($lines);

            $order->fill($attributes);
            $order->total = Money::fromCents($prepared['total']);

            if ($isNew) {
                $order->status = SupplierOrderStatus::Ordered;
                $order->created_by = $actor->id;
            } else {
                $order->disableLogging();
            }

            $order->save();
            $order->enableLogging();

            self::syncLines($order, $prepared['lines']);

            if (! $isNew) {
                self::logUpdate($order, $before, $linesBefore);
            }

            return $order->load(['supplier', 'customer', 'preform', 'lines']);
        });
    }

    /**
     * The lines with their totals, and the order total, in cents.
     *
     * @param  list<array{id: int|null, description: string, quantity: int, unit_price: string}>  $lines
     * @return array{lines: list<array{id: int|null, description: string, quantity: int, unit_price: string, line_total: string}>, total: int}
     */
    public static function prepare(array $lines): array
    {
        $prepared = [];
        $total = 0;

        foreach ($lines as $line) {
            $unit = Money::toCents($line['unit_price']);
            $lineTotal = $unit * $line['quantity'];
            $total += $lineTotal;

            $prepared[] = [
                'id' => $line['id'],
                'description' => $line['description'],
                'quantity' => $line['quantity'],
                'unit_price' => Money::fromCents($unit),
                'line_total' => Money::fromCents($lineTotal),
            ];
        }

        return ['lines' => $prepared, 'total' => $total];
    }

    /**
     * @param  list<array{id: int|null, description: string, quantity: int, unit_price: string, line_total: string}>  $lines
     */
    private static function syncLines(SupplierOrder $order, array $lines): void
    {
        $existing = $order->lines()->get()->keyBy('id');
        $kept = [];

        foreach ($lines as $position => $data) {
            /** @var SupplierOrderLine $line */
            $line = $existing->get($data['id']) ?? $order->lines()->make();
            $line->fill([
                'position' => $position,
                'description' => $data['description'],
                'quantity' => $data['quantity'],
                'unit_price' => $data['unit_price'],
                'line_total' => $data['line_total'],
            ])->save();
            $kept[] = $line->id;
        }

        $order->lines()->whereNotIn('id', $kept)->delete();
        $order->unsetRelation('lines');
    }

    /**
     * Each line as the timeline shows it, keyed by line id.
     *
     * @return array<int, array{name: string, quantity: int, unit_price: string, line_total: string}>
     */
    private static function snapshots(SupplierOrder $order): array
    {
        return $order->lines()->get()->mapWithKeys(fn (SupplierOrderLine $line): array => [$line->id => [
            'name' => $line->description,
            'quantity' => $line->quantity,
            'unit_price' => $line->unit_price,
            'line_total' => $line->line_total,
        ]])->all();
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<int, array{name: string, quantity: int, unit_price: string, line_total: string}>  $linesBefore
     */
    private static function logUpdate(SupplierOrder $order, array $before, array $linesBefore): void
    {
        $after = SupplierOrder::extractChanges($order->refresh());
        $changes = ['attributes' => [], 'old' => []];

        foreach ($after as $field => $value) {
            if (($before[$field] ?? null) !== $value) {
                $changes['attributes'][$field] = $value;
                $changes['old'][$field] = $before[$field] ?? null;
            }
        }

        $linesAfter = self::snapshots($order);

        if ($linesAfter !== $linesBefore) {
            $changes['attributes']['lines'] = $linesAfter;
            $changes['old']['lines'] = $linesBefore;
        }

        if ($changes['attributes'] === []) {
            return;
        }

        activity('supplier_orders')
            ->performedOn($order)
            ->event('updated')
            ->withChanges($changes)
            ->log('updated');
    }
}
