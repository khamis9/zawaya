<?php

namespace App\Support;

use App\Http\Resources\ActivityResource;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

/**
 * Queries behind the "Activity" tab of detail pages.
 *
 * With a viewer, entries that only changed what they may not see (cost
 * prices) are left out.
 */
class ActivityHistory
{
    /**
     * How many entries a timeline shows (most recent first).
     */
    public const int LIMIT = 50;

    /** The log cost changes are written to, for people with `profits.view` only. */
    public const string PROFITS_LOG = 'profits';

    /**
     * Everything that happened to a record.
     *
     * @return Collection<int, Activity>
     */
    public static function forSubject(Model $subject, ?User $viewer = null): Collection
    {
        return self::visibleTo(self::query()
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->get(), $viewer);
    }

    /**
     * A preform's own history together with its payments' (without customer
     * accounts, only the first payment's).
     *
     * @return Collection<int, Activity>
     */
    public static function forPreform(Preform $preform, ?User $viewer = null): Collection
    {
        // Left out of the query too, so they don't take up the timeline's limit.
        $payments = $preform->payments()->reorder()
            ->when($viewer !== null && ! $viewer->seesCustomerAccounts(), fn (Builder $query) => $query->shownWithoutAccounts())
            ->pluck('id')
            ->all();

        $entries = self::visibleTo(self::query()
            ->where(function (Builder $query) use ($preform, $payments): void {
                $query->where(fn (Builder $query) => $query
                    ->where('subject_type', $preform->getMorphClass())
                    ->where('subject_id', $preform->getKey()))
                    ->orWhere(fn (Builder $query) => $query
                        ->where('subject_type', (new Payment)->getMorphClass())
                        // A literal id list, not a subquery: with a subquery
                        // Postgres scans the whole activity log.
                        ->whereIn('subject_id', $payments));
            })
            // Cost changes are on the preform's profit page only: the preform
            // page may be on a screen a customer can see.
            ->where(fn (Builder $query) => $query->whereNull('log_name')->orWhere('log_name', '!=', self::PROFITS_LOG))
            ->get(), $viewer);

        // The factory's view gets no entry that touched money: no payments, and
        // no change to an amount or a price. Other entries stay.
        if ($viewer?->seesFactoryViewOnly()) {
            $entries = $entries
                ->reject(fn (Activity $activity): bool => $activity->subject_type === (new Payment)->getMorphClass())
                ->reject(fn (Activity $activity): bool => ActivityResource::changesMoney($activity))
                ->values();
        }

        return $entries;
    }

    /**
     * The cost changes of a preform, for its profit page.
     *
     * @return Collection<int, Activity>
     */
    public static function forPreformCosts(Preform $preform, User $viewer): Collection
    {
        return self::visibleTo(self::query()
            ->where('subject_type', $preform->getMorphClass())
            ->where('subject_id', $preform->getKey())
            ->where('log_name', self::PROFITS_LOG)
            ->get(), $viewer);
    }

    /**
     * A supplier's own history; with `$withMoney`, together with its payments'
     * (the supplier's orders have their own pages and history).
     *
     * @return Collection<int, Activity>
     */
    public static function forSupplier(Supplier $supplier, bool $withMoney = false): Collection
    {
        return self::query()
            ->where(function (Builder $query) use ($supplier, $withMoney): void {
                $query->where(fn (Builder $query) => $query
                    ->where('subject_type', $supplier->getMorphClass())
                    ->where('subject_id', $supplier->getKey()));

                if ($withMoney) {
                    $query->orWhere(fn (Builder $query) => $query
                        ->where('subject_type', (new SupplierPayment)->getMorphClass())
                        ->whereIn('subject_id', $supplier->supplierPayments()->reorder()->pluck('id')->all()));
                }
            })
            ->get();
    }

    /**
     * Changes made to a user, and changes the user made to other records.
     *
     * @return Collection<int, Activity>
     */
    public static function involving(User $user, ?User $viewer = null): Collection
    {
        // Two limited queries, each served by its index, merged here: one
        // query with OR scans the whole log for someone who caused most of it.
        $aboutUser = self::query()
            ->where('subject_type', $user->getMorphClass())
            ->where('subject_id', $user->getKey())
            ->get();
        $byUser = self::query()
            ->where('causer_type', $user->getMorphClass())
            ->where('causer_id', $user->getKey())
            ->get();

        return self::visibleTo(
            $aboutUser->merge($byUser)
                ->sortBy([['created_at', 'desc'], ['id', 'desc']])
                ->values()
                ->take(self::LIMIT),
            $viewer,
        );
    }

    /**
     * @return Builder<Activity>
     */
    private static function query(): Builder
    {
        return Activity::query()
            ->with(['causer', 'subject'])
            ->latest()
            ->latest('id')
            ->limit(self::LIMIT);
    }

    /**
     * @param  Collection<int, Activity>  $entries
     * @return Collection<int, Activity>
     */
    private static function visibleTo(Collection $entries, ?User $viewer): Collection
    {
        if ($viewer === null) {
            return $entries;
        }

        return $entries->reject(fn (Activity $activity): bool => ActivityResource::isHiddenFrom($activity, $viewer))->values();
    }
}
