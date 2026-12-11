<?php

namespace App\Support;

use App\Enums\PermissionName;
use App\Enums\StockKind;
use App\Enums\StockStatus;
use App\Models\Customer;
use App\Models\StockItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The goods list: showroom stock and customer goods kept in the warehouse.
 * Items in stock are shown by default; "all" is an explicit choice because a
 * table filter's default can't be cleared. The screen and the printed stock
 * list share this definition.
 */
class StockLog
{
    public const string ALL = 'all';

    public const string ARCHIVED = 'archived';

    /**
     * @return TableQuery<StockItem>
     */
    public static function table(Request $request, bool $canSeeArchived = false): TableQuery
    {
        $statuses = [...StockStatus::values(), self::ALL];

        if ($canSeeArchived) {
            $statuses[] = self::ARCHIVED;
        }

        return TableQuery::for(StockItem::query()->with(['media', 'pieces', 'customer', 'preform', 'furnitureModel.media', 'soldPreform.customer', 'showroomDisplayItem.furnitureModel', 'showroomDisplayItem.supplierItem']), $request)
            ->search(function (Builder $query, string $term): void {
                $like = '%'.SearchText::escapeLike(trim($term)).'%';

                $query->where(fn (Builder $query) => $query
                    ->where('name', 'ilike', $like)
                    ->orWhere('color', 'ilike', $like)
                    ->orWhere('location', 'ilike', $like)
                    ->orWhere('reason', 'ilike', $like)
                    ->orWhereHas('pieces', fn (Builder $pieces) => $pieces->where('name', 'ilike', $like))
                    ->orWhereHas('customer', fn (Builder $customer) => $customer->search($term)));
            })
            ->sortable([
                'stocked_on' => 'stocked_on',
                'name' => 'name',
                'quantity' => 'quantity',
                'status' => 'status',
            ], default: 'stocked_on', direction: 'desc')
            ->filter('status', fn (Builder $query, string $status) => match ($status) {
                self::ALL => $query,
                self::ARCHIVED => $query->onlyTrashed(),
                default => $query->where('status', $status),
            }, $statuses, default: StockStatus::InStock->value, searchDefault: self::ALL)
            ->filter('kind', fn (Builder $query, string $kind) => $query->where('kind', $kind), StockKind::values())
            ->filter('customer', fn (Builder $query, string $customer) => $query->where('customer_id', (int) $customer), self::customerIds())
            ->perPage([12, 24, 48, 96], 24)
            ->views(['grid', 'table'], 'grid');
    }

    /**
     * Customers who have goods here, for the customer filter.
     *
     * @return list<array{id: int, name: string}>
     */
    public static function customerOptions(): array
    {
        return array_values(Customer::withTrashed()
            ->whereIn('id', StockItem::withTrashed()->whereNotNull('customer_id')->select('customer_id'))
            ->orderBy('search_name')
            ->get(['id', 'name'])
            ->map(fn (Customer $customer): array => ['id' => $customer->id, 'name' => $customer->name])
            ->all());
    }

    /**
     * How many items and units are in stock, and what they are worth. The sale
     * value needs `models.view` and the cost value `models.view_cost`: the same
     * gates as the catalogue, so a figure is absent for anyone who may not see it.
     *
     * @return array{items: int, units: int, sale_value?: string, cost_value?: string}
     */
    public static function totals(?User $viewer): array
    {
        $row = StockItem::query()->where('status', StockStatus::InStock)
            ->selectRaw('count(*) as items, coalesce(sum(quantity), 0) as units, coalesce(sum(sale_price * quantity), 0) as sale_value, coalesce(sum(cost_price * quantity), 0) as cost_value')
            ->first();

        return [
            'items' => (int) $row?->getAttribute('items'),
            'units' => (int) $row?->getAttribute('units'),
            ...($viewer?->can(PermissionName::ModelsView->value) ? ['sale_value' => Money::fromCents(Money::toCents((string) $row?->getAttribute('sale_value')))] : []),
            ...($viewer?->can(PermissionName::ModelsViewCost->value) ? ['cost_value' => Money::fromCents(Money::toCents((string) $row?->getAttribute('cost_value')))] : []),
        ];
    }

    /**
     * How many units are in stock (not items: an item can be several sets).
     */
    public static function unitsInStock(): int
    {
        return (int) StockItem::query()->where('status', StockStatus::InStock)->sum('quantity');
    }

    /**
     * @return list<string>
     */
    private static function customerIds(): array
    {
        return array_map(fn (array $customer): string => (string) $customer['id'], self::customerOptions());
    }
}
