<?php

namespace App\Support;

use App\Enums\PreformStatus;
use App\Enums\WarehouseState;
use App\Models\Area;
use App\Models\Customer;
use App\Models\Preform;
use App\Models\WarehouseEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Http\Request;

/**
 * Customer orders in the warehouse (form 07), one row per order: a production
 * order or a supplier order that belongs to a preform, with where its goods
 * are (waiting, arrived, delivered, delivered directly). A preform whose
 * orders are all in is "ready for delivery" (WarehouseStates).
 *
 * "In warehouse" is the default view. The screen and the printed list share
 * this definition, and the dashboard counts read the same query. The factory
 * view never gets supplier orders.
 */
class WarehouseOrderLog
{
    public const string IN_WAREHOUSE = 'in_warehouse';

    public const string WAITING = 'waiting';

    public const string READY = 'ready';

    public const string DELIVERED = 'delivered';

    public const string ALL = 'all';

    /**
     * @return TableQuery<WarehouseEntry>
     */
    public static function table(Request $request): TableQuery
    {
        $factoryView = (bool) $request->user()?->seesFactoryViewOnly();

        return TableQuery::for(self::base($factoryView)->with('preform.customer.area'), $request)
            ->search(fn (Builder $query, string $term) => $query->whereHas('preform', fn (Builder $preform) => $preform->matching($term)))
            ->sortable([
                'delivery_date' => fn (Builder $query, string $direction) => $query->orderBy(
                    Preform::withTrashed()->select('delivery_date')->whereColumn('preforms.id', 'warehouse_entries.preform_id'),
                    $direction,
                ),
                'number' => fn (Builder $query, string $direction) => $query->orderBy(
                    Preform::withTrashed()->select('number')->whereColumn('preforms.id', 'warehouse_entries.preform_id'),
                    $direction,
                ),
                'customer' => fn (Builder $query, string $direction) => $query->orderBy(
                    Customer::withTrashed()->select('search_name')
                        ->join('preforms', 'preforms.customer_id', '=', 'customers.id')
                        ->whereColumn('preforms.id', 'warehouse_entries.preform_id'),
                    $direction,
                ),
                'arrived_on' => fn (Builder $query, string $direction) => $query->orderByRaw('warehouse_entries.arrived_on '.($direction === 'desc' ? 'DESC' : 'ASC').' NULLS LAST'),
            ], default: 'delivery_date')
            ->filter('stage', fn (Builder $query, string $stage) => self::applyStage($query, $stage), [self::IN_WAREHOUSE, self::WAITING, self::READY, self::DELIVERED, self::ALL], default: self::IN_WAREHOUSE, searchDefault: self::ALL)
            ->filter('area', fn (Builder $query, string $area) => $query->whereHas('preform.customer', fn (Builder $customer) => $customer->where('area_id', (int) $area)), self::areaIds())
            ->dateRange('delivery_from', 'delivery_to', 'delivery_date', 'preform')
            ->perPage([50, 100, 200], 50);
    }

    /**
     * Orders in the warehouse now, waiting for their delivery.
     */
    public static function inWarehouseCount(bool $factoryView = false): int
    {
        return self::applyStage(self::base($factoryView), self::IN_WAREHOUSE)->count();
    }

    /**
     * Orders still to arrive, and how many of them belong to a preform already
     * past its delivery date.
     *
     * @return array{count: int, late: int}
     */
    public static function waiting(bool $factoryView = false): array
    {
        $waiting = self::applyStage(self::base($factoryView), self::WAITING);

        return [
            'count' => (clone $waiting)->count(),
            'late' => (clone $waiting)->whereHas('preform', fn (Builder $preform) => $preform->whereDate('delivery_date', '<', today()))->count(),
        ];
    }

    /**
     * Preforms (not orders) whose orders are all in and wait for the delivery.
     */
    public static function readyCount(): int
    {
        return Preform::query()->whereIn('status', self::waitingStatuses())->readyForDelivery()->count();
    }

    /**
     * @param  Builder<WarehouseEntry>  $query
     * @return Builder<WarehouseEntry>
     */
    private static function applyStage(Builder $query, string $stage): Builder
    {
        $waitingForDelivery = fn (Builder $preform) => $preform->whereNull('preforms.deleted_at')->whereIn('preforms.status', self::waitingStatuses());

        return match ($stage) {
            self::IN_WAREHOUSE => $query->where('warehouse_entries.state', WarehouseState::Arrived->value)->whereHas('preform', $waitingForDelivery),
            self::WAITING => $query->where('warehouse_entries.state', WarehouseState::Waiting->value)->whereHas('preform', $waitingForDelivery),
            self::READY => $query->where('warehouse_entries.state', WarehouseState::Arrived->value)->whereHas('preform', $waitingForDelivery)
                ->whereRaw(new Expression('exists (select 1 from preforms where preforms.id = warehouse_entries.preform_id and '.WarehouseStates::TOTAL.' = '.WarehouseStates::COMPLETE.')')),
            self::DELIVERED => $query->whereIn('warehouse_entries.state', WarehouseState::deliveredValues()),
            default => $query,
        };
    }

    /**
     * Every list shows live preforms only: a deleted or cancelled one has no
     * orders to bring.
     *
     * @return Builder<WarehouseEntry>
     */
    private static function base(bool $factoryView): Builder
    {
        return WarehouseEntry::source(withSupplierOrders: ! $factoryView)
            ->whereHas('preform', fn (Builder $preform) => $preform->whereNull('preforms.deleted_at')->where('preforms.status', '<>', PreformStatus::Cancelled->value));
    }

    /**
     * @return list<string>
     */
    private static function waitingStatuses(): array
    {
        return [PreformStatus::Active->value, PreformStatus::Pending->value];
    }

    /**
     * @return list<string>
     */
    private static function areaIds(): array
    {
        return array_values(Area::query()->pluck('id')->map(fn (int $id): string => (string) $id)->all());
    }
}
