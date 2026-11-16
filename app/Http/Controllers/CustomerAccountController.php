<?php

namespace App\Http\Controllers;

use App\Enums\CustomerType;
use App\Http\Resources\AccountResource;
use App\Http\Resources\AreaResource;
use App\Http\Resources\CustomerAccountResource;
use App\Http\Resources\CustomerResource;
use App\Models\Area;
use App\Models\Customer;
use App\Support\CustomerBalances;
use App\Support\CustomerLedger;
use App\Support\TableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Customer accounts (حسابات الزبائن): what each customer ordered, paid and
 * still owes, and the ledger behind it. Admin and accounting only
 * (customer_accounts.view on every route).
 */
class CustomerAccountController extends Controller
{
    /** "No payment in the last N days" choices. */
    private const array QUIET_DAYS = ['30', '60', '90'];

    public function index(Request $request): Response
    {
        $table = TableQuery::for(CustomerBalances::query()->with('area'), $request)
            ->search(fn (Builder $query, string $term) => $query->search($term))
            ->sortable([
                'customer' => 'customers.search_name',
                'ordered' => fn (Builder $query, string $direction) => $query->orderBy('ordered_total', $direction),
                'paid' => fn (Builder $query, string $direction) => $query->orderBy('paid_total', $direction),
                'remaining' => fn (Builder $query, string $direction) => $query->orderBy('remaining_total', $direction),
                'last_payment' => fn (Builder $query, string $direction) => $query->orderByRaw('account_payments.last_payment_on '.($direction === 'desc' ? 'DESC NULLS LAST' : 'ASC NULLS FIRST')),
            ], default: 'remaining', direction: 'desc')
            ->filter('balance', fn (Builder $query, string $balance) => $balance === 'owing'
                ? $query->whereRaw(CustomerBalances::REMAINING.' > 0')
                : $query, ['owing', 'all'], default: 'owing', searchDefault: 'all')
            ->filter('area', fn (Builder $query, string $area) => $query->where('customers.area_id', (int) $area), $this->areaIds())
            ->filter('type', fn (Builder $query, string $type) => $query->where('customers.type', $type), CustomerType::values())
            ->filter('quiet', fn (Builder $query, string $days) => $query->where(fn (Builder $quiet) => $quiet
                ->whereNull('account_payments.last_payment_on')
                ->orWhere('account_payments.last_payment_on', '<', today()->subDays((int) $days)->toDateString())), self::QUIET_DAYS);

        return Inertia::render('customer-accounts/index', [
            'accounts' => CustomerAccountResource::collection($table->paginate()),
            'table' => $table->state(),
            'summary' => CustomerBalances::summary(),
            'areas' => fn () => AreaResource::collection(Area::query()->orderBy('search_name')->get()),
        ]);
    }

    public function show(Customer $customer): Response
    {
        return Inertia::render('customer-accounts/show', [
            'customer' => new CustomerResource($customer->load('area')),
            'account' => new AccountResource(CustomerLedger::for($customer)),
        ]);
    }

    /**
     * @return list<string>
     */
    private function areaIds(): array
    {
        return array_values(Area::query()->pluck('id')->map(fn (int $id): string => (string) $id)->all());
    }
}
