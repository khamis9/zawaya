<?php

namespace App\Http\Controllers;

use App\Actions\Preforms\ChangePreformStatus;
use App\Actions\Preforms\SavePreform;
use App\Enums\PaymentKind;
use App\Enums\PermissionName;
use App\Enums\PreformStatus;
use App\Http\Requests\ChangePreformStatusRequest;
use App\Http\Requests\SavePreformRequest;
use App\Http\Resources\ActivityResource;
use App\Http\Resources\AreaResource;
use App\Http\Resources\CustomerResource;
use App\Http\Resources\FurnitureModelResource;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\PreformResource;
use App\Http\Resources\ProductionOrderResource;
use App\Models\Area;
use App\Models\Customer;
use App\Models\FurnitureModel;
use App\Models\Preform;
use App\Models\User;
use App\Support\ActivityHistory;
use App\Support\TableQuery;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Preforms: the sales contracts at the heart of the system.
 */
class PreformController extends Controller
{
    public function index(Request $request): Response
    {
        $statuses = PreformStatus::values();

        if ($request->user()?->can(PermissionName::PreformsDelete->value)) {
            $statuses[] = 'deleted';
        }

        $table = TableQuery::for(Preform::query()->with(['customer.area', 'seller'])->withSum('payments', 'amount'), $request)
            ->search(function (Builder $query, string $term): void {
                $number = ltrim($term, '# ');

                $query->where(function (Builder $query) use ($term, $number): void {
                    $query->whereHas('customer', fn (Builder $customer) => $customer->search($term));

                    if (ctype_digit($number) && strlen($number) <= 18) {
                        $query->orWhere('number', (int) $number);
                    }
                });
            })
            ->sortable([
                'number' => 'number',
                'customer' => fn (Builder $query, string $direction) => $query->orderBy(
                    Customer::withTrashed()->select('search_name')->whereColumn('customers.id', 'preforms.customer_id'),
                    $direction,
                ),
                'order_date' => 'order_date',
                'delivery_date' => 'delivery_date',
                'total' => 'total',
                'remaining' => fn (Builder $query, string $direction) => $query->orderByRaw(
                    'total - COALESCE((SELECT SUM(amount) FROM payments WHERE payments.preform_id = preforms.id), 0) '.($direction === 'desc' ? 'DESC' : 'ASC'),
                ),
            ], default: 'number', direction: 'desc')
            ->filter('status', fn (Builder $query, string $status) => $status === 'deleted'
                ? $query->onlyTrashed()
                : $query->where('status', $status), $statuses, default: PreformStatus::Active->value)
            ->filter('seller', fn (Builder $query, string $seller) => $query->where('seller_id', (int) $seller), $this->sellerIds())
            ->filter('area', fn (Builder $query, string $area) => $query->whereHas('customer', fn (Builder $customer) => $customer->where('area_id', (int) $area)), $this->areaIds())
            ->dateRange('delivery_from', 'delivery_to', 'delivery_date');

        return Inertia::render('preforms/index', [
            'preforms' => PreformResource::collection($table->paginate()),
            'table' => $table->state(),
            'areas' => fn () => AreaResource::collection(Area::query()->orderBy('search_name')->get()),
            'sellers' => fn () => User::withTrashed()->whereKey($this->sellerIds())->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(Request $request): Response
    {
        $customer = $request->integer('customer') ? Customer::query()->with('area')->find($request->integer('customer')) : null;

        return Inertia::render('preforms/form', [
            'preform' => null,
            'first_payment' => null,
            'line_models' => (object) [],
            'sellers' => $this->sellerOptions(null),
            'customer' => $customer === null ? null : new CustomerResource($customer),
        ]);
    }

    public function store(SavePreformRequest $request): RedirectResponse
    {
        $preform = SavePreform::handle(null, $request->draft(), $request->user());

        Toast::success('preforms.toasts.created', ['number' => $preform->displayNumber()]);

        return to_route('preforms.show', $preform);
    }

    public function show(Request $request, Preform $preform): Response
    {
        $user = $request->user();

        abort_if($preform->trashed() && ! $user?->can(PermissionName::PreformsDelete->value), 404);

        $preform->load([
            'customer.area',
            'seller',
            'creator',
            'canceller',
            'lines' => fn ($lines) => $lines->withCount(['productionOrders' => fn ($orders) => $orders->whereNull('cancelled_at')])->with(['pieces', 'furnitureModel.media']),
        ]);

        return Inertia::render('preforms/show', [
            'preform' => new PreformResource($preform),
            'payments' => PaymentResource::collection($preform->payments()->with('receiver')->get()),
            'production_orders' => Inertia::defer(fn () => $user?->can(PermissionName::ProductionOrdersView->value)
                ? ProductionOrderResource::collection($preform->productionOrders()->with(['items', 'line.pieces', 'preform.customer.area'])->latest('id')->get())
                : []),
            'activity' => Inertia::defer(fn () => ActivityResource::collection(ActivityHistory::forPreform($preform, $user))),
        ]);
    }

    public function edit(Preform $preform): Response|RedirectResponse
    {
        if (! $preform->isEditable()) {
            Toast::error('preforms.errors.read_only');

            return to_route('preforms.show', $preform);
        }

        $preform->load(['customer.area', 'lines' => fn ($lines) => $lines->withCount(['productionOrders' => fn ($orders) => $orders->whereNull('cancelled_at')])->with('pieces')]);

        // Each catalog line's model with its pieces, so the form can offer them.
        $models = FurnitureModel::withTrashed()
            ->with(['pieces', 'media'])
            ->whereKey($preform->lines->pluck('furniture_model_id')->filter()->unique()->all())
            ->get()
            ->mapWithKeys(fn (FurnitureModel $model): array => [$model->id => new FurnitureModelResource($model)]);

        return Inertia::render('preforms/form', [
            'preform' => new PreformResource($preform),
            'first_payment' => ($first = $preform->payments()->where('kind', PaymentKind::FirstPayment)->first()) === null ? null : new PaymentResource($first),
            'line_models' => (object) $models->all(),
            'sellers' => $this->sellerOptions($preform->seller_id),
            'customer' => new CustomerResource($preform->customer),
        ]);
    }

    public function update(SavePreformRequest $request, Preform $preform): RedirectResponse
    {
        if (! $preform->isEditable()) {
            Toast::error('preforms.errors.read_only');

            return to_route('preforms.show', $preform);
        }

        SavePreform::handle($preform, $request->draft(), $request->user());

        Toast::success('preforms.toasts.updated', ['number' => $preform->displayNumber()]);

        return to_route('preforms.show', $preform);
    }

    /**
     * Pending, active or archived (delivered). Cancelling has its own route.
     */
    public function status(ChangePreformStatusRequest $request, Preform $preform): RedirectResponse
    {
        $target = $request->status();

        if (! $preform->status->canMoveTo($target)) {
            Toast::error('preforms.errors.invalid_status_change');

            return back();
        }

        ChangePreformStatus::handle($preform, $target, $request->validated('note'));

        Toast::success('preforms.toasts.status_'.$target->value, ['number' => $preform->displayNumber()]);

        return back();
    }

    /**
     * Hide a preform entered by mistake. One with payments or sent production
     * orders is a real sale: it has to be cancelled instead.
     */
    public function destroy(Preform $preform): RedirectResponse
    {
        if ($preform->payments()->exists() || $preform->productionOrders()->sent()->exists()) {
            Toast::error('preforms.errors.cannot_delete');

            return back();
        }

        $preform->disableLogging();
        $preform->delete();
        $preform->enableLogging();

        activity('preforms')->performedOn($preform)->event('removed')->log('removed');

        Toast::success('preforms.toasts.deleted', ['number' => $preform->displayNumber()]);

        return to_route('preforms.index');
    }

    public function restore(Preform $preform): RedirectResponse
    {
        $preform->restore();

        Toast::success('preforms.toasts.restored', ['number' => $preform->displayNumber()]);

        return back();
    }

    /**
     * Active users who can be chosen as the seller, plus the current seller.
     *
     * @return list<array{id: int, name: string}>
     */
    private function sellerOptions(?int $currentSellerId): array
    {
        return array_values(User::withTrashed()
            ->where(fn (Builder $query) => $query
                ->whereIn('id', User::query()->sellers()->select('users.id'))
                ->orWhere('id', $currentSellerId ?? 0))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])
            ->all());
    }

    /**
     * @return list<string>
     */
    private function sellerIds(): array
    {
        return array_values(Preform::withTrashed()->distinct()->pluck('seller_id')->map(fn (int $id): string => (string) $id)->all());
    }

    /**
     * @return list<string>
     */
    private function areaIds(): array
    {
        return array_values(Area::query()->pluck('id')->map(fn (int $id): string => (string) $id)->all());
    }
}
