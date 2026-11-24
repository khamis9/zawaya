<?php

namespace App\Actions\WeeklyPlans;

use App\Models\User;
use App\Models\WeeklyPlan;
use App\Support\Notifier;
use App\Support\WeeklyPlanBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Take (or retake) the snapshot of one week. The scheduler runs it on Sunday
 * night for the week starting the next day; an admin can regenerate it.
 *
 * The first snapshot of a week tells everyone with a section that it's ready;
 * a regeneration is logged but doesn't notify again.
 */
class GenerateWeeklyPlan
{
    public static function handle(CarbonImmutable $date, ?User $actor = null): WeeklyPlan
    {
        $weekStart = WeeklyPlan::mondayOf($date);

        return DB::transaction(function () use ($weekStart, $actor): WeeklyPlan {
            $plan = WeeklyPlan::query()->whereDate('week_start', $weekStart)->lockForUpdate()->first();
            $isNew = $plan === null;

            $plan ??= new WeeklyPlan(['week_start' => $weekStart]);
            $plan->fill([
                'generated_at' => now(),
                'generated_by' => $actor?->id,
                'data' => WeeklyPlanBuilder::build($weekStart),
            ])->save();

            activity('weekly_plans')
                ->performedOn($plan)
                ->causedBy($actor)
                ->event($isNew ? 'generated' : 'regenerated')
                ->withProperties(['week_start' => $weekStart->toDateString()])
                ->log($isNew ? 'generated' : 'regenerated');

            if ($isNew) {
                Notifier::weeklyPlanReady($plan, $actor?->id);
            }

            return $plan;
        });
    }
}
