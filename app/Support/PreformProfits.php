<?php

namespace App\Support;

use App\Enums\PreformStatus;
use App\Models\Preform;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The profits list: every preform that is neither cancelled nor deleted, as
 * the screen, its totals and the print read it. The same rules as
 * PreformProfit, in SQL (a test keeps them equal).
 */
class PreformProfits
{
    public const string MISSING_ONLY = 'only';

    public const string MISSING_NONE = 'complete';

    /** Supplier order lines that count for the preform line `pl`. */
    private const string BOUGHT = "FROM supplier_order_lines sol JOIN supplier_orders so ON so.id = sol.supplier_order_id WHERE sol.preform_line_id = pl.id AND so.deleted_at IS NULL AND so.status <> 'cancelled'";

    /**
     * Counted supplier order lines of the preform's orders that are linked to
     * none of its lines ("Other supplier costs").
     */
    private const string UNLINKED = "FROM supplier_order_lines sol JOIN supplier_orders so ON so.id = sol.supplier_order_id WHERE so.preform_id = preforms.id AND sol.preform_line_id IS NULL AND so.deleted_at IS NULL AND so.status <> 'cancelled'";

    /** What a preform costs, correlated to `preforms.id`: its lines, then the unlinked supplier lines. */
    public const string COST_SQL = "((SELECT COALESCE(SUM((CASE WHEN pl.source <> 'supplier' THEN COALESCE(pl.cost_total, 0) ELSE 0 END) + (CASE WHEN pl.source <> 'factory' THEN COALESCE((SELECT SUM(sol.line_total) ".self::BOUGHT.'), 0) ELSE 0 END)), 0) FROM preform_lines pl WHERE pl.preform_id = preforms.id) + (SELECT COALESCE(SUM(sol.line_total), 0) '.self::UNLINKED.'))';

    /** Whether any line of the preform, or any unlinked supplier line, misses a cost or part of one. */
    public const string MISSING_SQL = "(EXISTS (SELECT 1 FROM preform_lines pl WHERE pl.preform_id = preforms.id AND ((pl.source <> 'supplier' AND (pl.cost_total IS NULL OR pl.cost_incomplete)) OR (pl.source <> 'factory' AND (NOT EXISTS (SELECT 1 ".self::BOUGHT.') OR EXISTS (SELECT 1 '.self::BOUGHT.' AND sol.unit_price IS NULL))))) OR EXISTS (SELECT 1 '.self::UNLINKED.' AND sol.unit_price IS NULL))';

    /**
     * @return list<string>
     */
    public static function statuses(): array
    {
        return [PreformStatus::Active->value, PreformStatus::Pending->value, PreformStatus::Archived->value];
    }

    /**
     * Rows carry `profit_cost` (what it costs) and `cost_missing`.
     *
     * @return TableQuery<Preform>
     */
    public static function table(Request $request): TableQuery
    {
        $query = Preform::query()
            ->where('preforms.status', '!=', PreformStatus::Cancelled)
            ->with(['customer', 'seller'])
            ->select('preforms.*')
            ->selectRaw(self::COST_SQL.' as profit_cost')
            ->selectRaw(self::MISSING_SQL.' as cost_missing');

        return TableQuery::for($query, $request)
            ->search(fn (Builder $query, string $term) => $query->matching($term))
            ->sortable([
                'number' => 'number',
                'order_date' => 'order_date',
                'total' => 'total',
                'cost' => fn (Builder $query, string $direction) => $query->orderByRaw(self::COST_SQL.' '.self::direction($direction)),
                'profit' => fn (Builder $query, string $direction) => $query->orderByRaw('preforms.total - '.self::COST_SQL.' '.self::direction($direction)),
                'percent' => fn (Builder $query, string $direction) => $query->orderByRaw('(preforms.total - '.self::COST_SQL.') / NULLIF(preforms.total, 0) '.self::direction($direction).' NULLS LAST'),
            ], default: 'number', direction: 'desc')
            ->filter('status', fn (Builder $query, string $status) => $query->where('preforms.status', $status), self::statuses())
            ->filter('seller', fn (Builder $query, string $seller) => $query->where('seller_id', (int) $seller), self::sellerIds())
            ->filter('missing', fn (Builder $query, string $missing) => $query->whereRaw(($missing === self::MISSING_ONLY ? '' : 'NOT ').self::MISSING_SQL), [self::MISSING_ONLY, self::MISSING_NONE])
            ->dateRange('from', 'to', 'order_date')
            ->perPage([25, 50, 100], 50);
    }

    /**
     * Totals of everything the filters select, in cents. The percentage is of
     * all sales together, so a small order doesn't weigh like a large one.
     *
     * @param  TableQuery<Preform>  $table
     * @return array{count: int, missing: int, sales: int, cost: int, profit: int, percent: float|null}
     */
    public static function summary(TableQuery $table): array
    {
        $row = DB::query()
            ->fromSub($table->filteredQuery()->toBase(), 'listed')
            ->selectRaw('COUNT(*) as count, COUNT(*) FILTER (WHERE cost_missing) as missing, COALESCE(SUM(total), 0) as sales, COALESCE(SUM(profit_cost), 0) as cost')
            ->first();

        $sales = Money::toCents((string) $row->sales);
        $cost = Money::toCents((string) $row->cost);

        return [
            'count' => (int) $row->count,
            'missing' => (int) $row->missing,
            'sales' => $sales,
            'cost' => $cost,
            'profit' => $sales - $cost,
            'percent' => PreformProfit::percent($sales - $cost, $sales),
        ];
    }

    /**
     * Everyone who sold a listed preform, for the seller filter.
     *
     * @return list<array{id: int, name: string}>
     */
    public static function sellers(): array
    {
        return array_values(User::withTrashed()
            ->whereIn('id', Preform::query()->select('seller_id'))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])
            ->all());
    }

    /**
     * @return list<string>
     */
    private static function sellerIds(): array
    {
        return array_map(fn (array $seller): string => (string) $seller['id'], self::sellers());
    }

    /** @return 'ASC'|'DESC' */
    private static function direction(string $direction): string
    {
        return $direction === 'desc' ? 'DESC' : 'ASC';
    }
}
