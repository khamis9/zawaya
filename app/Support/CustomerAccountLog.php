<?php

namespace App\Support;

use App\Enums\CustomerType;
use App\Models\Area;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The customer accounts list as the screen and the printed list both read it,
 * so the print shows exactly what the filters select.
 *
 * Customers who owe are shown by default; "all" is an explicit choice because
 * a table filter's default can't be cleared.
 */
class CustomerAccountLog
{
    /** "No payment in the last N days" choices. */
    public const array QUIET_DAYS = ['30', '60', '90'];

    public const string OVERDUE = 'overdue';

    /**
     * @return TableQuery<Customer>
     */
    public static function table(Request $request): TableQuery
    {
        return TableQuery::for(CustomerBalances::query()->with('area'), $request)
            ->search(fn (Builder $query, string $term) => $query->search($term))
            ->sortable([
                'customer' => 'customers.search_name',
                'ordered' => fn (Builder $query, string $direction) => $query->orderBy('ordered_total', $direction),
                'paid' => fn (Builder $query, string $direction) => $query->orderBy('paid_total', $direction),
                'remaining' => fn (Builder $query, string $direction) => $query->orderBy('remaining_total', $direction),
                'last_payment' => fn (Builder $query, string $direction) => $query->orderByRaw('account_payments.last_payment_on '.($direction === 'desc' ? 'DESC NULLS LAST' : 'ASC NULLS FIRST')),
                'next_payment' => fn (Builder $query, string $direction) => $query->orderByRaw('account_preforms.next_payment_on '.($direction === 'desc' ? 'DESC' : 'ASC').' NULLS LAST'),
            ], default: 'remaining', direction: 'desc')
            ->filter('balance', fn (Builder $query, string $balance) => $balance === 'owing'
                ? $query->whereRaw(CustomerBalances::REMAINING.' > 0')
                : $query, ['owing', 'all'], default: 'owing', searchDefault: 'all')
            ->filter('area', fn (Builder $query, string $area) => $query->where('customers.area_id', (int) $area), self::areaIds())
            ->filter('type', fn (Builder $query, string $type) => $query->where('customers.type', $type), CustomerType::values())
            ->filter('quiet', fn (Builder $query, string $days) => $query->where(fn (Builder $quiet) => $quiet
                ->whereNull('account_payments.last_payment_on')
                ->orWhere('account_payments.last_payment_on', '<', today()->subDays((int) $days)->toDateString())), self::QUIET_DAYS)
            // The earliest next payment date is only over preforms with a balance.
            ->filter('next_payment', fn (Builder $query) => $query->where('account_preforms.next_payment_on', '<', today()->toDateString()), [self::OVERDUE]);
    }

    /**
     * @return list<string>
     */
    private static function areaIds(): array
    {
        return array_values(Area::query()->pluck('id')->map(fn (int $id): string => (string) $id)->all());
    }
}
