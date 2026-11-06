<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

/**
 * Queries behind the "Activity" tab of detail pages.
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
    public static function forSubject(Model $subject): Collection
    {
        return self::query()
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->get();
    }

    /**
     * Changes made to a user, and changes the user made to other records.
     *
     * @return Collection<int, Activity>
     */
    public static function involving(User $user): Collection
    {
        return self::query()
            ->where(function (Builder $query) use ($user): void {
                $query->where(fn (Builder $query) => $query
                    ->where('subject_type', $user->getMorphClass())
                    ->where('subject_id', $user->getKey()))
                    ->orWhere(fn (Builder $query) => $query
                        ->where('causer_type', $user->getMorphClass())
                        ->where('causer_id', $user->getKey()));
            })
            ->get();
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
}
