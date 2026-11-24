<?php

namespace App\Http\Controllers;

use App\Actions\WeeklyPlans\GenerateWeeklyPlan;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Support\Toast;
use App\Support\WeeklyPlanView;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The weekly plan page: the current week by default, any past (or the coming)
 * week with `?week=`. Each viewer sees only their sections (`WeeklyPlanView`).
 */
class WeeklyPlanController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $monday = WeeklyPlan::mondayFromQuery($request->query('week')) ?? WeeklyPlan::mondayOf(CarbonImmutable::today());
        $plan = WeeklyPlan::query()->whereDate('week_start', $monday)->with('generator')->first();

        return Inertia::render('weekly-plan/index', [
            'week_start' => $monday->toDateString(),
            'current_week' => WeeklyPlan::mondayOf(CarbonImmutable::today())->toDateString(),
            'plan' => $plan === null ? null : [
                ...WeeklyPlanView::for($plan, $user),
                'generated_by' => $plan->generator?->name,
            ],
            'weeks' => WeeklyPlan::query()
                ->orderByDesc('week_start')
                ->limit(104)
                ->pluck('week_start')
                ->map(fn (CarbonImmutable $week): string => $week->toDateString())
                ->all(),
            'sees_amounts' => WeeklyPlanView::seesAmounts($user),
            'factory_view' => $user->seesFactoryViewOnly(),
        ]);
    }

    /**
     * Take the snapshot again with today's data (admin), or for the first time
     * when the scheduler hasn't run for that week. Logged.
     */
    public function regenerate(Request $request, string $week): RedirectResponse
    {
        $monday = WeeklyPlan::mondayFromQuery($week);
        abort_if($monday === null, 404);

        /** @var User $user */
        $user = $request->user();
        $existed = WeeklyPlan::query()->whereDate('week_start', $monday)->exists();

        GenerateWeeklyPlan::handle($monday, $user);

        Toast::success($existed ? 'weekly_plan.toasts.regenerated' : 'weekly_plan.toasts.generated');

        return to_route('weekly-plan.index', ['week' => $monday->toDateString()]);
    }
}
