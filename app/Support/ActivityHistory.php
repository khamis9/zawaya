<?php

namespace App\Support;

use App\Http\Resources\ActivityResource;
use App\Models\Payment;
use App\Models\Preform;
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
     * A preform's own history together with its payments'.
     *
     * @return Collection<int, Activity>
     */
    public static function forPreform(Preform $preform, ?User $viewer = null): Collection
    {
        return self::visibleTo(self::query()
            ->where(function (Builder $query) use ($preform): void {
                $query->where(fn (Builder $query) => $query
                    ->where('subject_type', $preform->getMorphClass())
                    ->where('subject_id', $preform->getKey()))
                    ->orWhere(fn (Builder $query) => $query
                        ->where('subject_type', (new Payment)->getMorphClass())
                        ->whereIn('subject_id', $preform->payments()->select('id')->reorder()));
            })
            ->get(), $viewer);
    }

    /**
     * Changes made to a user, and changes the user made to other records.
     *
     * @return Collection<int, Activity>
     */
    public static function involving(User $user, ?User $viewer = null): Collection
    {
        return self::visibleTo(self::query()
            ->where(function (Builder $query) use ($user): void {
                $query->where(fn (Builder $query) => $query
                    ->where('subject_type', $user->getMorphClass())
                    ->where('subject_id', $user->getKey()))
                    ->orWhere(fn (Builder $query) => $query
                        ->where('causer_type', $user->getMorphClass())
                        ->where('causer_id', $user->getKey()));
            })
            ->get(), $viewer);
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
