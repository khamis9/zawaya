<?php

namespace App\Support;

use App\Enums\SupplierOrderStatus;
use App\Models\Customer;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The supplier orders list (كشف تواصي الموردين) as the screen and the printed
 * log both read it, so the print shows exactly what the filters select.
 *
 * Orders waiting for their goods are shown by default; "all" is an explicit
 * choice because a table filter's default can't be cleared.
 */
class SupplierOrderLog
{
    public const string ALL = 'all';

    public const string DELETED = 'deleted';

    /**
     * @return TableQuery<SupplierOrder>
     */
    public static function table(Request $request, bool $canSeeDeleted = false): TableQuery
    {
        $statuses = [...SupplierOrderStatus::values(), self::ALL];

        if ($canSeeDeleted) {
            $statuses[] = self::DELETED;
        }

        return TableQuery::for(SupplierOrder::query()->with(['supplier', 'customer', 'lines']), $request)
            ->search(fn (Builder $query, string $term) => self::search($query, $term))
            ->sortable([
                'ordered_on' => 'ordered_on',
                'supplier' => fn (Builder $query, string $direction) => $query->orderBy(
                    Supplier::withTrashed()->select('search_name')->whereColumn('suppliers.id', 'supplier_orders.supplier_id'),
                    $direction,
                ),
                'customer' => fn (Builder $query, string $direction) => $query->orderBy(
                    Customer::withTrashed()->select('search_name')->whereColumn('customers.id', 'supplier_orders.customer_id'),
                    $direction,
                ),
                'receipt_date' => fn (Builder $query, string $direction) => $query->orderByRaw('COALESCE(supplier_orders.received_on, supplier_orders.expected_on) '.($direction === 'desc' ? 'DESC' : 'ASC').' NULLS LAST'),
                'voucher_number' => 'voucher_number',
                'total' => 'total',
                'status' => 'status',
            ], default: 'ordered_on', direction: 'desc')
            ->filter('status', fn (Builder $query, string $status) => match ($status) {
                self::ALL => $query,
                self::DELETED => $query->onlyTrashed(),
                default => $query->where('status', $status),
            }, $statuses, default: SupplierOrderStatus::Ordered->value, searchDefault: self::ALL)
            ->filter('sent', function (Builder $query, string $sent): void {
                if ($sent !== self::ALL) {
                    $sent === 'sent' ? $query->whereNotNull('sent_at') : $query->whereNull('sent_at');
                }
            }, [self::ALL, 'sent', 'not_sent'])
            ->filter('supplier', fn (Builder $query, string $supplier) => $query->where('supplier_id', (int) $supplier), self::supplierIds())
            ->dateRange('from', 'to', 'ordered_on')
            ->perPage([25, 50, 100], 50);
    }

    /**
     * @param  Builder<SupplierOrder>  $query
     */
    private static function search(Builder $query, string $term): void
    {
        $query->where(function (Builder $query) use ($term): void {
            $query->whereHas('supplier', fn (Builder $supplier) => $supplier->search($term))
                ->orWhereHas('customer', fn (Builder $customer) => $customer->search($term))
                ->orWhere('voucher_number', 'ilike', '%'.SearchText::escapeLike(trim($term)).'%');
        });
    }

    /**
     * @return list<string>
     */
    private static function supplierIds(): array
    {
        return array_values(Supplier::withTrashed()->pluck('id')->map(fn (int $id): string => (string) $id)->all());
    }
}
