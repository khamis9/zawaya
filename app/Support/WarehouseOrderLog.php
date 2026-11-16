<?php

namespace App\Support;

use App\Models\Area;
use App\Models\Customer;
use App\Models\Preform;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Customer orders in the warehouse (form 07): every active preform, whether its
 * goods have arrived in the warehouse yet, and when it is to be delivered.
 *
 * "In warehouse" is the default view; "not received yet" shows what is still
 * missing, soonest delivery first, so lateness is easy to see. The screen and
 * the printed list share this definition, and the dashboard count reads the
 * same scopes.
 */
class WarehouseOrderLog
{
    public const string IN_WAREHOUSE = 'in_warehouse';

    public const string WAITING = 'waiting';

    public const string ALL = 'all';

    /**
     * @return TableQuery<Preform>
     */
    public static function table(Request $request): TableQuery
    {
        $query = Preform::query()
            ->deliverable()
            ->with(['customer.area', 'lines.pieces', 'warehouseReceiver']);

        return TableQuery::for($query, $request)
            ->search(fn (Builder $query, string $term) => $query->matching($term))
            ->sortable([
                'delivery_date' => 'delivery_date',
                'number' => 'number',
                'customer' => fn (Builder $query, string $direction) => $query->orderBy(
                    Customer::withTrashed()->select('search_name')->whereColumn('customers.id', 'preforms.customer_id'),
                    $direction,
                ),
                'received_on' => fn (Builder $query, string $direction) => $query->orderByRaw('preforms.warehouse_received_on '.($direction === 'desc' ? 'DESC' : 'ASC').' NULLS LAST'),
            ], default: 'delivery_date')
            ->filter('stage', fn (Builder $query, string $stage) => match ($stage) {
                self::IN_WAREHOUSE => $query->inWarehouse(),
                self::WAITING => $query->notInWarehouse(),
                default => $query,
            }, [self::IN_WAREHOUSE, self::WAITING, self::ALL], default: self::IN_WAREHOUSE, searchDefault: self::ALL)
            ->filter('area', fn (Builder $query, string $area) => $query->whereHas('customer', fn (Builder $customer) => $customer->where('area_id', (int) $area)), self::areaIds())
            ->dateRange('delivery_from', 'delivery_to', 'delivery_date')
            ->perPage([50, 100, 200], 50);
    }

    /**
     * Orders whose goods are in the warehouse waiting for their delivery.
     */
    public static function inWarehouseCount(): int
    {
        return Preform::query()->deliverable()->inWarehouse()->count();
    }

    /**
     * Orders still to arrive, and how many of them are already past their
     * delivery date.
     *
     * @return array{count: int, late: int}
     */
    public static function waiting(): array
    {
        $waiting = Preform::query()->deliverable()->notInWarehouse();

        return [
            'count' => (clone $waiting)->count(),
            'late' => (clone $waiting)->whereDate('delivery_date', '<', today())->count(),
        ];
    }

    /**
     * @return list<string>
     */
    private static function areaIds(): array
    {
        return array_values(Area::query()->pluck('id')->map(fn (int $id): string => (string) $id)->all());
    }
}
