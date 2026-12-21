<?php

namespace App\Http\Controllers;

use App\Actions\Payments\DeliverPreform;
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
use App\Http\Resources\MaintenanceRequestResource;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\PreformResource;
use App\Http\Resources\PreformSupplierOrderResource;
use App\Http\Resources\ProductionOrderResource;
use App\Models\Area;
use App\Models\Customer;
use App\Models\FurnitureModel;
use App\Models\Preform;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\ActivityHistory;
use App\Support\SupplierPrefill;
use App\Support\TableQuery;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Preforms: the sales contracts at the heart of the system.
 */
class PreformController extends Controller
{
    public function index(Request $request): Response
    {
        // "all" is an explicit choice (a default can't be cleared); a typed search starts there.
        $statuses = [...PreformStatus::values(), 'all'];

        if ($request->user()?->can(PermissionName::PreformsDelete->value)) {
            $statuses[] = 'deleted';
        }

        $table = TableQuery::for(Preform::query()->with(['customer.area', 'seller'])->withPaid(), $request)
            ->search(fn (Builder $query, string $term) => $query->matching($term))
            ->sortable([
                'number' => 'number',
                'customer' => fn (Builder $query, string $direction) => $query->orderBy(
                    Customer::withTrashed()->select('search_name')->whereColumn('customers.id', 'preforms.customer_id'),
                    $direction,
                ),
                'order_date' => 'order_date',
                'delivery_date' => 'delivery_date',
                'total' => 'total',
                // Nothing is owed on a cancelled preform (Preform::owedCents()).
                'remaining' => fn (Builder $query, string $direction) => $query->orderByRaw(
                    Preform::OWED_SQL.' '.($direction === 'desc' ? 'DESC' : 'ASC'),
                ),
            ], default: 'number', direction: 'desc')
            ->filter('status', fn (Builder $query, string $status) => match ($status) {
                'deleted' => $query->onlyTrashed(),
                'all' => $query,
                default => $query->where('status', $status),
            }, $statuses, default: PreformStatus::Active->value, searchDefault: 'all')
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

    /**
     * Live preforms matching a number or customer, for the preform picker (JSON).
     *
     * @return list<array{id: int, number: int, status: string, customer_id: int, customer_name: string, delivery_date: string}>
     */
    public function search(Request $request): array
    {
        $term = (string) $request->query('q', '');

        $preforms = Preform::query()
            ->with('customer')
            ->where('status', '!=', PreformStatus::Cancelled)
            // A maintenance request points at one of its own customer's preforms.
            ->when($request->integer('customer') > 0, fn (Builder $query) => $query->where('customer_id', $request->integer('customer')))
            ->when($term !== '', fn (Builder $query) => $query->matching($term))
            ->latest('number')
            ->limit(10)
            ->get()
            ->map(fn (Preform $preform): array => [
                'id' => $preform->id,
                'number' => $preform->number,
                'status' => $preform->status->value,
                'customer_id' => $preform->customer_id,
                'customer_name' => $preform->customer->name,
                'delivery_date' => $preform->delivery_date->toDateString(),
            ]);

        return array_values($preforms->all());
    }

    public function create(Request $request): Response
    {
        $customer = $request->integer('customer') ? Customer::query()->with('area')->find($request->integer('customer')) : null;

        return Inertia::render('preforms/form', [
            'preform' => null,
            'first_payment' => null,
            // Prefills the delivery date of a new preform; 0 for none.
            'delivery_lead_days' => SystemSetting::current()->default_delivery_lead_days,
            'line_models' => (object) [],
            'sellers' => $this->sellerOptions(null),
            'customer' => $customer === null ? null : new CustomerResource($customer),
        ]);
    }

    public function store(SavePreformRequest $request): RedirectResponse
    {
        $preform = SavePreform::handle(null, $request->draft(), $request->user(), $request->lineImages());

        Toast::success('preforms.toasts.created', ['number' => $preform->displayNumber()]);

        return to_route('preforms.show', $preform);
    }

    public function show(Request $request, Preform $preform): Response
    {
        $user = $request->user();

        abort_if($preform->trashed() && ! $user?->can(PermissionName::PreformsDelete->value), 404);

        // Closures, so a partial reload of the deferred tabs doesn't rebuild
        // the preform and its payments the page already has.
        return Inertia::render('preforms/show', [
            'preform' => fn () => new PreformResource($preform->load([
                'customer.area',
                'seller',
                'creator',
                'canceller',
                // Paid, remaining and held read these once instead of three queries.
                'payments',
                // Where each line went (the factory, suppliers) comes from the orders.
                'lines' => fn ($lines) => $lines->withCount(['productionOrders' => fn ($orders) => $orders->whereNull('cancelled_at')])->with(['pieces', 'furnitureModel.media', 'media', 'productionOrders', 'supplierOrderLines.order.supplier']),
            ])),
            // Without customer accounts: the first payment only (the paid and
            // remaining totals come with the preform).
            // Payments are money: none for the factory's view.
            'payments' => fn () => $user === null || $user->seesFactoryViewOnly()
                ? []
                : PaymentResource::collection($preform->payments()
                    ->when(! $user->seesCustomerAccounts(), fn (Builder $payments) => $payments->shownWithoutAccounts())
                    ->with(['receiver', 'voider', 'related.preform', 'preform'])
                    ->get()),
            // Where money held on a cancelled preform can be moved.
            'transfer_targets' => fn () => $preform->heldCents() > 0 && $user?->can(PermissionName::CustomerAccountsUpdate->value) && ! $user->seesFactoryViewOnly()
                ? PreformResource::collection(Preform::query()->where('customer_id', $preform->customer_id)->whereKeyNot($preform->id)->where('status', '!=', PreformStatus::Cancelled)->withPaid()->orderBy('order_date')->get())
                : [],
            'production_orders' => Inertia::defer(fn () => $user?->can(PermissionName::ProductionOrdersView->value)
                ? ProductionOrderResource::collection($preform->productionOrders()->with(['items.media', 'line.pieces', 'preform.customer.area'])->latest('id')->get())
                : []),
            // Goods ordered from outside suppliers: status and dates only, never prices.
            'supplier_orders' => Inertia::defer(fn () => PreformSupplierOrderResource::collection(
                $preform->supplierOrders()->with(['supplier', 'lines'])->orderBy('ordered_on')->orderBy('id')->get(),
            )),
            // What the lines offer a new supplier order (never their internal notes).
            'supplier_prefill' => Inertia::defer(fn () => $user?->can(PermissionName::SupplierOrdersCreate->value) && $preform->isEditable()
                ? SupplierPrefill::for(Preform::query()->with(['lines.pieces', 'lines.media', 'lines.supplierOrderLines.order'])->findOrFail($preform->id))
                : []),
            // After-sales requests for this sale.
            'maintenance' => Inertia::defer(fn () => $user?->can(PermissionName::MaintenanceView->value)
                ? MaintenanceRequestResource::collection($preform->maintenanceRequests()->with(['customer.area', 'preform', 'media'])->latest('requested_on')->latest('id')->get())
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

        $preform->load(['customer.area', 'lines' => fn ($lines) => $lines->withCount(['productionOrders' => fn ($orders) => $orders->whereNull('cancelled_at')])->with(['pieces', 'media'])]);

        // Each catalog line's model, and the models of its pieces (a line can hold
        // several), with their pieces, so the form can offer them.
        $models = FurnitureModel::withTrashed()
            ->with(['pieces', 'media'])
            ->whereKey($preform->lines->pluck('furniture_model_id')
                ->merge($preform->lines->flatMap(fn ($line) => $line->pieces->pluck('furniture_model_id')))
                ->filter()->unique()->all())
            ->get()
            ->mapWithKeys(fn (FurnitureModel $model): array => [$model->id => new FurnitureModelResource($model)]);

        return Inertia::render('preforms/form', [
            'preform' => new PreformResource($preform),
            'first_payment' => ($first = $preform->payments()->counted()->where('kind', PaymentKind::FirstPayment)->first()) === null ? null : new PaymentResource($first),
            'line_models' => (object) $models->all(),
            'sellers' => $this->sellerOptions($preform->seller_id),
            'customer' => new CustomerResource($preform->customer),
        ]);
    }

    public function update(SavePreformRequest $request, Preform $preform): RedirectResponse
    {
        // Checked again under the row lock: a status change or a payment
        // committed meanwhile must not be overwritten.
        $saved = DB::transaction(function () use ($request, $preform): bool {
            if (! $preform->refreshLocked()->isEditable()) {
                return false;
            }

            SavePreform::handle($preform, $request->draft(), $request->user(), $request->lineImages());

            return true;
        });

        if (! $saved) {
            Toast::error('preforms.errors.read_only');

            return to_route('preforms.show', $preform);
        }

        Toast::success('preforms.toasts.updated', ['number' => $preform->displayNumber()]);

        return to_route('preforms.show', $preform);
    }

    /**
     * Pending, active or archived (delivered). Cancelling has its own route.
     */
    public function status(ChangePreformStatusRequest $request, Preform $preform): RedirectResponse
    {
        $target = $request->status();

        // Under the row lock, so a double tap or a cancel at the same moment
        // finds the status the first request left.
        $changed = DB::transaction(function () use ($request, $preform, $target): bool {
            if ($preform->refreshLocked()->trashed() || ! $preform->status->canMoveTo($target)) {
                return false;
            }

            $target === PreformStatus::Archived
                ? DeliverPreform::handle($preform, $request->validated('note'), $request->collectedAmount(), $request->collectedMethod(), $request->user())
                : ChangePreformStatus::handle($preform, $target, $request->validated('note'));

            return true;
        });

        if (! $changed) {
            Toast::error('preforms.errors.invalid_status_change');

            return back();
        }

        Toast::success('preforms.toasts.status_'.$target->value, ['number' => $preform->displayNumber()]);

        return back();
    }

    /**
     * Hide a preform entered by mistake. One with payments or sent production
     * orders is a real sale: it has to be cancelled instead.
     */
    public function destroy(Preform $preform): RedirectResponse
    {
        // Locked first: a payment being recorded holds the same lock, so it is
        // either committed (and seen here) or waits until the preform is gone.
        $deleted = DB::transaction(function () use ($preform): bool {
            $preform->refreshLocked();

            if ($preform->trashed() || $preform->payments()->exists() || $preform->productionOrders()->sent()->exists()) {
                return false;
            }

            $preform->disableLogging();
            $preform->delete();
            $preform->enableLogging();

            activity('preforms')->performedOn($preform)->event('removed')->log('removed');

            return true;
        });

        if (! $deleted) {
            Toast::error('preforms.errors.cannot_delete');

            return back();
        }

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
