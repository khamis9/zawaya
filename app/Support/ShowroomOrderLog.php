<?php

namespace App\Support;

use App\Enums\PreformStatus;
use App\Models\Area;
use App\Models\Customer;
use App\Models\Preform;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The showroom orders log (كشف تواصي الصالة): active and pending preforms,
 * grouped by delivery date. Nothing is typed into it; it reads the preforms.
 *
 * The screen and the printed log share this definition, so the print shows
 * exactly what the filters on screen select.
 */
class ShowroomOrderLog
{
    /**
     * Only today onward unless the user asks for all dates or picks a range.
     */
    public const string UPCOMING = 'upcoming';

    public const string ALL_DATES = 'all';

    /**
     * @return TableQuery<Preform>
     */
    public static function table(Request $request): TableQuery
    {
        $query = Preform::query()
            ->with(['customer.area', 'lines.pieces', 'lines.productionOrders', 'lines.supplierOrderLines.order.supplier'])
            ->whereIn('status', [PreformStatus::Active, PreformStatus::Pending]);

        return TableQuery::for($query, $request)
            ->search(fn (Builder $query, string $term) => $query->matching($term))
            ->sortable([
                'delivery_date' => 'delivery_date',
                'number' => 'number',
                'order_date' => 'order_date',
                'customer' => fn (Builder $query, string $direction) => $query->orderBy(
                    Customer::withTrashed()->select('search_name')->whereColumn('customers.id', 'preforms.customer_id'),
                    $direction,
                ),
            ], default: 'delivery_date')
            ->filter('status', fn (Builder $query, string $status) => $query->where('status', $status), [PreformStatus::Active->value, PreformStatus::Pending->value])
            ->filter('area', fn (Builder $query, string $area) => $query->whereHas('customer', fn (Builder $customer) => $customer->where('area_id', (int) $area)), self::areaIds())
            // A chosen date range replaces "upcoming": an explicit range may be in the past.
            ->filter('period', function (Builder $query, string $period) use ($request): void {
                if ($period === self::UPCOMING && ! self::hasRange($request)) {
                    $query->whereDate('delivery_date', '>=', today());
                }
            }, [self::UPCOMING, self::ALL_DATES], default: self::UPCOMING, searchDefault: self::ALL_DATES)
            ->dateRange('delivery_from', 'delivery_to', 'delivery_date')
            ->perPage([50, 100, 200], 100);
    }

    /**
     * How many orders fall on each delivery date, for the whole selection
     * (not only the page on screen).
     *
     * @param  TableQuery<Preform>  $table
     * @return array<string, int>
     */
    public static function dateCounts(TableQuery $table): array
    {
        /** @var array<string, int> $counts */
        $counts = $table->filteredQuery()
            ->reorder()
            ->selectRaw('delivery_date, count(*) as total')
            ->groupBy('delivery_date')
            ->pluck('total', 'delivery_date')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();

        return $counts;
    }

    private static function hasRange(Request $request): bool
    {
        $filter = $request->query('filter');

        return is_array($filter) && (filled($filter['delivery_from'] ?? null) || filled($filter['delivery_to'] ?? null));
    }

    /**
     * @return list<string>
     */
    private static function areaIds(): array
    {
        return array_values(Area::query()->pluck('id')->map(fn (int $id): string => (string) $id)->all());
    }
}
