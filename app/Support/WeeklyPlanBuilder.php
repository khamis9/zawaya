<?php

namespace App\Support;

use App\Enums\MaintenanceStatus;
use App\Enums\PreformStatus;
use App\Enums\SupplierOrderStatus;
use App\Enums\WarehouseState;
use App\Models\MaintenanceRequest;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderItem;
use App\Models\SupplierOrder;
use App\Models\SupplierOrderLine;
use App\Models\WarehouseEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Builds the weekly plan's snapshot for one week (Monday to Sunday).
 *
 * Everything is a raw value: ids, names typed by users, ISO dates, enum values
 * and amounts as decimal strings. Nothing is translated here, so the same
 * snapshot reads in English and Arabic. The snapshot holds every section;
 * `WeeklyPlanView` decides what each viewer may see (prices never reach the
 * factory, money only reaches the people allowed to see it).
 *
 * Each figure comes from its module's own definition: `DeliverySchedule`,
 * `Preform::deliverable()` / `inWarehouse()`, `LineSummary`, `CustomerBalances`,
 * `SupplierBalances`.
 */
final class WeeklyPlanBuilder
{
    /** A customer counts as late to pay after this many days without a payment. */
    public const int STALE_PAYMENT_DAYS = 30;

    /**
     * @return array<string, mixed>
     */
    public static function build(CarbonImmutable $weekStart): array
    {
        $from = $weekStart->toDateString();
        $to = $weekStart->addDays(6)->toDateString();

        $deliveries = self::deliveries($weekStart, $from, $to);

        return [
            'week_start' => $from,
            'week_end' => $to,
            'factory' => self::factory($weekStart, $from, $to),
            'deliveries' => $deliveries,
            'suppliers' => self::suppliers($from, $to),
            'maintenance' => self::maintenance($from, $to),
            'warehouse' => self::warehouse(),
            'money' => self::money($deliveries),
        ];
    }

    /**
     * Production orders the factory still has to finish: their preform is
     * delivered this week (or was due before it) and hasn't reached the
     * warehouse. Cancelled orders are left out; drafts are kept for the
     * showroom and hidden from the factory by `WeeklyPlanView`.
     *
     * @return array{days: list<array<string, mixed>>, overdue: list<array<string, mixed>>}
     */
    private static function factory(CarbonImmutable $weekStart, string $from, string $to): array
    {
        $orders = ProductionOrder::query()
            ->whereNull('cancelled_at')
            ->where('warehouse_state', WarehouseState::Waiting->value)
            ->whereIn('preform_id', Preform::query()
                ->deliverable()
                ->whereDate('delivery_date', '<=', $to)
                ->select('id'))
            ->with(['preform.customer.area', 'items'])
            ->get()
            ->sortBy([
                fn (ProductionOrder $a, ProductionOrder $b): int => $a->preform?->delivery_date <=> $b->preform?->delivery_date,
                fn (ProductionOrder $a, ProductionOrder $b): int => ($a->preform->delivery_position ?? PHP_INT_MAX) <=> ($b->preform->delivery_position ?? PHP_INT_MAX),
                fn (ProductionOrder $a, ProductionOrder $b): int => $a->preform?->number <=> $b->preform?->number,
                fn (ProductionOrder $a, ProductionOrder $b): int => $a->id <=> $b->id,
            ])
            ->map(fn (ProductionOrder $order): array => self::factoryOrder($order))
            ->values();

        return [
            'days' => self::byDay($weekStart, $orders->all(), 'orders'),
            'overdue' => array_values($orders->filter(fn (array $order): bool => $order['delivery_date'] < $from)->all()),
        ];
    }

    /**
     * Only what the factory's own screens show: no prices, no phone.
     *
     * @return array<string, mixed>
     */
    private static function factoryOrder(ProductionOrder $order): array
    {
        /** @var Preform $preform */
        $preform = $order->preform;

        return [
            'id' => $order->id,
            'type' => $order->type->value,
            'model_name' => $order->model_name,
            'color' => $order->color,
            'details' => $order->details,
            'items' => $order->items->map(fn (ProductionOrderItem $item): array => [
                'name' => $item->name,
                'size' => $item->size_type,
                'quantity' => $item->quantity,
                'notes' => $item->notes,
            ])->all(),
            'sent' => $order->sent_at !== null,
            'updated_after_sending' => $order->updated_after_sending_at !== null,
            'needs_review' => $order->needsReview(),
            'preform_id' => $preform->id,
            'preform_number' => $preform->number,
            'customer' => $preform->customer->name,
            'area' => $preform->customer->area->name,
            'delivery_date' => $preform->delivery_date->toDateString(),
        ];
    }

    /**
     * The week's deliveries, day by day in route order (`DeliverySchedule`).
     *
     * @return array{days: list<array<string, mixed>>, overdue_count: int}
     */
    private static function deliveries(CarbonImmutable $weekStart, string $from, string $to): array
    {
        $rows = DeliverySchedule::withDetails(DeliverySchedule::between($from, $to))->get()
            ->map(fn (Preform $preform): array => [
                'preform_id' => $preform->id,
                'number' => $preform->number,
                'customer' => $preform->customer->name,
                'area' => $preform->customer->area->name,
                'address' => $preform->customer->address,
                'floor' => $preform->customer->floor,
                'goods' => LineSummary::all($preform->lines),
                'warehouse_progress' => WarehouseStates::progress($preform),
                'remaining' => Money::fromCents(max(0, $preform->owedCents())),
                'delivery_date' => $preform->delivery_date->toDateString(),
            ]);

        return [
            'days' => self::byDay($weekStart, $rows->all(), 'deliveries'),
            'overdue_count' => Preform::query()->deliverable()->whereDate('delivery_date', '<', $from)->count(),
        ];
    }

    /**
     * Supplier orders still waiting, expected this week or already late.
     *
     * @return array{expected: list<array<string, mixed>>, overdue: list<array<string, mixed>>}
     */
    private static function suppliers(string $from, string $to): array
    {
        $orders = SupplierOrder::query()
            ->where('status', SupplierOrderStatus::Ordered)
            ->whereNotNull('expected_on')
            ->whereDate('expected_on', '<=', $to)
            ->with(['supplier', 'customer', 'preform.customer', 'lines'])
            ->orderBy('expected_on')
            ->orderBy('id')
            ->get()
            ->map(fn (SupplierOrder $order): array => [
                'id' => $order->id,
                'supplier' => $order->supplier->name,
                'customer' => $order->customer->name ?? $order->preform?->customer->name,
                'preform_id' => $order->preform_id,
                'preform_number' => $order->preform?->number,
                'voucher_number' => $order->voucher_number,
                'ordered_on' => $order->ordered_on->toDateString(),
                'expected_on' => $order->expected_on?->toDateString(),
                'items' => $order->lines->map(fn (SupplierOrderLine $line): string => $line->summary())->all(),
                'total' => $order->total,
            ]);

        return [
            'expected' => array_values($orders->filter(fn (array $order): bool => $order['expected_on'] >= $from)->all()),
            'overdue' => array_values($orders->filter(fn (array $order): bool => $order['expected_on'] < $from)->all()),
        ];
    }

    /**
     * Visits planned this week, and open requests nobody has planned yet.
     *
     * @return array{scheduled: list<array<string, mixed>>, unscheduled: list<array<string, mixed>>}
     */
    private static function maintenance(string $from, string $to): array
    {
        $row = fn (MaintenanceRequest $request): array => [
            'id' => $request->id,
            'customer' => $request->customer->name,
            'phone' => Phone::present($request->customer->phone)['display'] ?? null,
            'area' => $request->customer->area->name,
            'details' => $request->details,
            'handled_by' => $request->handled_by,
            'requested_on' => $request->requested_on->toDateString(),
            'visit_on' => $request->visit_on?->toDateString(),
        ];

        return [
            'scheduled' => array_values(MaintenanceRequest::query()
                ->where('status', MaintenanceStatus::Scheduled)
                ->whereDate('visit_on', '>=', $from)
                ->whereDate('visit_on', '<=', $to)
                ->with('customer.area')
                ->orderBy('visit_on')
                ->orderBy('id')
                ->get()->map($row)->all()),
            'unscheduled' => array_values(MaintenanceRequest::query()
                ->where('status', MaintenanceStatus::Open)
                ->whereNull('visit_on')
                ->with('customer.area')
                ->orderBy('requested_on')
                ->orderBy('id')
                ->get()->map($row)->all()),
        ];
    }

    /**
     * Orders sitting in the warehouse now (a production order or a supplier
     * order for a preform), waiting for the delivery. A row also says whether
     * its preform is ready for delivery.
     *
     * @return array{orders: list<array<string, mixed>>}
     */
    private static function warehouse(): array
    {
        $entries = WarehouseEntry::source()
            ->where('warehouse_entries.state', WarehouseState::Arrived->value)
            ->whereHas('preform', fn ($preform) => $preform->whereNull('preforms.deleted_at')->whereIn('preforms.status', [PreformStatus::Active->value, PreformStatus::Pending->value]))
            ->with(['preform.customer.area', 'preform.lines.pieces'])
            ->get();

        WarehouseEntry::loadOrders($entries);

        return [
            'orders' => array_values($entries
                ->sortBy([
                    fn (WarehouseEntry $a, WarehouseEntry $b): int => $a->preform->delivery_date <=> $b->preform->delivery_date,
                    fn (WarehouseEntry $a, WarehouseEntry $b): int => $a->preform->number <=> $b->preform->number,
                    fn (WarehouseEntry $a, WarehouseEntry $b): int => strcmp($a->row_key, $b->row_key),
                ])
                ->map(fn (WarehouseEntry $entry): array => [
                    'preform_id' => $entry->preform->id,
                    'number' => $entry->preform->number,
                    'customer' => $entry->preform->customer->name,
                    'area' => $entry->preform->customer->area->name,
                    'kind' => $entry->kind,
                    'label' => $entry->order instanceof SupplierOrder ? $entry->order->supplier->name : $entry->order?->model_name,
                    'received_on' => $entry->arrived_on,
                    'delivery_date' => $entry->preform->delivery_date->toDateString(),
                    'ready' => $entry->preform_ready,
                    'goods' => LineSummary::all($entry->preform->lines),
                ])->values()->all()),
        ];
    }

    /**
     * What to collect on this week's deliveries, customers who haven't paid in
     * a month while owing, and what we owe suppliers.
     *
     * @param  array{days: list<array<string, mixed>>, overdue_count: int}  $deliveries
     * @return array{to_collect: string, stale_customers: list<array<string, mixed>>, owed_to_suppliers: string}
     */
    private static function money(array $deliveries): array
    {
        $toCollect = 0;

        foreach ($deliveries['days'] as $day) {
            foreach (is_array($day['deliveries'] ?? null) ? $day['deliveries'] : [] as $delivery) {
                $toCollect += is_array($delivery) && is_string($delivery['remaining'] ?? null) ? Money::toCents($delivery['remaining']) : 0;
            }
        }

        return [
            'to_collect' => Money::fromCents($toCollect),
            'stale_customers' => self::staleCustomers(),
            'owed_to_suppliers' => Money::fromCents(SupplierBalances::outstandingCents()),
        ];
    }

    /**
     * Customers who owe money and haven't paid anything for STALE_PAYMENT_DAYS
     * days: counted from their last payment, or from their first order when
     * they never paid. Biggest balance first.
     *
     * @return list<array<string, mixed>>
     */
    private static function staleCustomers(): array
    {
        $cutoff = today()->subDays(self::STALE_PAYMENT_DAYS)->toDateString();

        $balances = CustomerBalances::query()
            ->addSelect(['first_order_on' => Preform::query()
                ->selectRaw('MIN(order_date)')
                ->whereColumn('preforms.customer_id', 'customers.id')
                ->where('status', '!=', PreformStatus::Cancelled->value)]);

        return array_values(DB::query()
            ->fromSub($balances->toBase(), 'balances')
            ->where('remaining_total', '>', 0)
            ->whereRaw('COALESCE(last_payment_on, first_order_on) < ?', [$cutoff])
            ->orderByDesc('remaining_total')
            ->orderBy('name')
            ->get(['id', 'name', 'phone', 'remaining_total', 'last_payment_on'])
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'phone' => Phone::present($row->phone)['display'] ?? null,
                'balance' => Money::fromCents(Money::toCents((string) $row->remaining_total)),
                'last_payment_on' => $row->last_payment_on === null ? null : CarbonImmutable::parse($row->last_payment_on)->toDateString(),
            ])
            ->all());
    }

    /**
     * Seven days from Monday, each with its rows (rows carry `delivery_date`).
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private static function byDay(CarbonImmutable $weekStart, array $rows, string $key): array
    {
        $days = [];

        for ($offset = 0; $offset < 7; $offset++) {
            $date = $weekStart->addDays($offset)->toDateString();
            $days[] = [
                'date' => $date,
                $key => array_values(array_filter($rows, fn (array $row): bool => $row['delivery_date'] === $date)),
            ];
        }

        return $days;
    }
}
