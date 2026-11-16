<?php

namespace App\Support;

use App\Enums\MaintenanceStatus;
use App\Models\Area;
use App\Models\Customer;
use App\Models\MaintenanceRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The maintenance list in the paper form's columns (form 06): customer, phone,
 * request date, visit date, area and details, plus the status.
 *
 * Requests still to be handled (open and scheduled) are shown by default; "all"
 * is an explicit choice because a table filter's default can't be cleared. The
 * screen and the printed list share this definition, and the dashboard count
 * reads the same scope.
 */
class MaintenanceLog
{
    public const string UNFINISHED = 'unfinished';

    public const string ALL = 'all';

    public const string ARCHIVED = 'archived';

    /**
     * @return TableQuery<MaintenanceRequest>
     */
    public static function table(Request $request, bool $canSeeArchived = false): TableQuery
    {
        $statuses = [self::UNFINISHED, ...MaintenanceStatus::values(), self::ALL];

        if ($canSeeArchived) {
            $statuses[] = self::ARCHIVED;
        }

        return TableQuery::for(MaintenanceRequest::query()->with(['customer.area', 'preform']), $request)
            ->search(function (Builder $query, string $term): void {
                $query->where(fn (Builder $query) => $query
                    ->whereHas('customer', fn (Builder $customer) => $customer->search($term))
                    ->orWhere('details', 'ilike', '%'.SearchText::escapeLike(trim($term)).'%'));
            })
            ->sortable([
                'requested_on' => 'requested_on',
                'visit_on' => fn (Builder $query, string $direction) => $query->orderByRaw('maintenance_requests.visit_on '.($direction === 'desc' ? 'DESC' : 'ASC').' NULLS LAST'),
                'customer' => fn (Builder $query, string $direction) => $query->orderBy(
                    Customer::withTrashed()->select('search_name')->whereColumn('customers.id', 'maintenance_requests.customer_id'),
                    $direction,
                ),
                'area' => fn (Builder $query, string $direction) => $query->orderBy(
                    Area::query()->select('areas.search_name')
                        ->join('customers', 'customers.area_id', '=', 'areas.id')
                        ->whereColumn('customers.id', 'maintenance_requests.customer_id'),
                    $direction,
                ),
                'status' => 'status',
            ], default: 'requested_on', direction: 'desc')
            ->filter('status', fn (Builder $query, string $status) => match ($status) {
                self::ALL => $query,
                self::UNFINISHED => $query->unfinished(),
                self::ARCHIVED => $query->onlyTrashed(),
                default => $query->where('status', $status),
            }, $statuses, default: self::UNFINISHED, searchDefault: self::ALL)
            ->filter('area', fn (Builder $query, string $area) => $query->whereHas('customer', fn (Builder $customer) => $customer->where('area_id', (int) $area)), self::areaIds())
            ->dateRange('from', 'to', 'requested_on')
            ->perPage([25, 50, 100], 50);
    }

    /**
     * Requests still to be handled: the list's default view.
     */
    public static function unfinishedCount(): int
    {
        return MaintenanceRequest::query()->unfinished()->count();
    }

    /**
     * @return list<string>
     */
    private static function areaIds(): array
    {
        return array_values(Area::query()->pluck('id')->map(fn (int $id): string => (string) $id)->all());
    }
}
