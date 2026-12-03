<?php

namespace App\Support;

use App\Enums\WarehouseState;
use App\Models\PreformLine;

/**
 * Where a preform line went: to the factory and/or to suppliers, and how far
 * each has got. The one definition, used by the preform page and the showroom
 * orders log (screen and print). Showroom only: it names suppliers, so it is
 * never part of anything the factory can open.
 *
 * Load `productionOrders` and `supplierOrderLines.order.supplier` first.
 */
class LineDestinations
{
    /**
     * States: factory `draft` | `sent`; supplier `not_sent` | `sent`; both
     * `arrived` | `delivered`; and `missing` when the line should go there but
     * no order has been made yet. Cancelled and deleted orders don't count.
     *
     * @return list<array{kind: 'factory'|'supplier', order_id: int|null, supplier: string|null, state: string, sent_on: string|null}>
     */
    public static function of(PreformLine $line): array
    {
        $factory = [];

        foreach ($line->productionOrders->whereNull('cancelled_at')->sortBy('id') as $order) {
            $factory[] = [
                'kind' => 'factory',
                'order_id' => $order->id,
                'supplier' => null,
                'state' => self::arrival($order->warehouse_state) ?? ($order->sent_at === null ? 'draft' : 'sent'),
                'sent_on' => $order->sent_at?->toDateString(),
            ];
        }

        if ($factory === [] && $line->source->makesProductionOrder()) {
            $factory = [self::missing('factory')];
        }

        $supplier = [];

        // One entry per order, however many of its lines are for this one.
        foreach ($line->supplierOrderLines->unique('supplier_order_id') as $orderLine) {
            $order = $orderLine->order;

            if ($order === null || $order->isCancelled()) {
                continue;
            }

            $supplier[] = [
                'kind' => 'supplier',
                'order_id' => $order->id,
                'supplier' => $order->supplier->name,
                'state' => self::arrival($order->warehouse_state)
                    ?? ($order->isReceived() ? 'arrived' : ($order->isSent() ? 'sent' : 'not_sent')),
                'sent_on' => $order->sent_at?->toDateString(),
            ];
        }

        if ($supplier === [] && $line->source->ordersFromSupplier()) {
            $supplier = [self::missing('supplier')];
        }

        return [...$factory, ...$supplier];
    }

    private static function arrival(WarehouseState $state): ?string
    {
        return match ($state) {
            WarehouseState::Waiting => null,
            WarehouseState::Arrived => 'arrived',
            WarehouseState::Delivered, WarehouseState::DeliveredDirectly => 'delivered',
        };
    }

    /**
     * @param  'factory'|'supplier'  $kind
     * @return array{kind: 'factory'|'supplier', order_id: null, supplier: null, state: 'missing', sent_on: null}
     */
    private static function missing(string $kind): array
    {
        return ['kind' => $kind, 'order_id' => null, 'supplier' => null, 'state' => 'missing', 'sent_on' => null];
    }

    /**
     * One destination in words, in the current language: "Factory: sent",
     * "Sofa Co: not sent" (the printed log).
     *
     * @param  array{kind: string, supplier: string|null, state: string}  $destination
     */
    public static function describe(array $destination): string
    {
        $who = $destination['supplier'] ?? __($destination['kind'] === 'factory' ? 'destinations.factory' : 'destinations.supplier');

        return $who.': '.__('destinations.state.'.$destination['state']);
    }
}
