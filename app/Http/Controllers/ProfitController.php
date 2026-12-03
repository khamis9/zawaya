<?php

namespace App\Http\Controllers;

use App\Actions\Profits\UpdateLineCost;
use App\Enums\PermissionName;
use App\Http\Requests\UpdateLineCostRequest;
use App\Http\Resources\ActivityResource;
use App\Http\Resources\PreformProfitResource;
use App\Http\Resources\PreformProfitRowResource;
use App\Models\Preform;
use App\Models\PreformLine;
use App\Models\User;
use App\Support\ActivityHistory;
use App\Support\Money;
use App\Support\PreformProfits;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Profit per preform (الأرباح): what was earned after the discount. Its own
 * pages, behind `profits.view`; no cost is sent anywhere else.
 */
class ProfitController extends Controller
{
    public function index(Request $request): Response
    {
        $table = PreformProfits::table($request);

        return Inertia::render('profits/index', [
            'profits' => PreformProfitRowResource::collection($table->paginate()),
            'table' => $table->state(),
            'summary' => function () use ($table): array {
                $summary = PreformProfits::summary($table);

                return [
                    ...$summary,
                    'sales' => Money::fromCents($summary['sales']),
                    'cost' => Money::fromCents($summary['cost']),
                    'profit' => Money::fromCents($summary['profit']),
                ];
            },
            'sellers' => fn () => PreformProfits::sellers(),
        ]);
    }

    public function show(Request $request, Preform $preform): Response
    {
        abort_if($preform->isCancelled(), 404);

        /** @var User $user */
        $user = $request->user();
        $preform->load(['customer', 'seller', 'lines.pieces', 'lines.supplierOrderLines.order.supplier']);

        return Inertia::render('profits/show', [
            'preform' => new PreformProfitResource($preform),
            'can_edit_cost' => $user->can(PermissionName::ModelsViewCost->value),
            'activity' => Inertia::defer(fn () => ActivityResource::collection(ActivityHistory::forPreformCosts($preform, $user))),
        ]);
    }

    public function updateLineCost(UpdateLineCostRequest $request, Preform $preform, PreformLine $line): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        UpdateLineCost::handle($preform, $line, $request->cost(), $user);

        Toast::success('toast.cost_saved');

        return back();
    }
}
