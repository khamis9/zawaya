<?php

namespace App\Http\Controllers;

use App\Actions\ProductionOrders\CancelProductionOrder;
use App\Actions\ProductionOrders\GenerateProductionOrders;
use App\Actions\ProductionOrders\SaveProductionOrder;
use App\Enums\PermissionName;
use App\Enums\ProductionOrderStatus;
use App\Enums\ProductionOrderType;
use App\Http\Requests\CancelProductionOrderRequest;
use App\Http\Requests\SaveProductionOrderRequest;
use App\Http\Resources\ActivityResource;
use App\Http\Resources\FactoryProductionOrderResource;
use App\Http\Resources\ProductionOrderResource;
use App\Models\Customer;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\User;
use App\Support\ActivityHistory;
use App\Support\Notifier;
use App\Support\TableQuery;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Production orders. The showroom works on them; the factory gets a stripped
 * view of the ones that were sent (see User::seesFactoryViewOnly).
 */
class ProductionOrderController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $factoryView = $user->seesFactoryViewOnly();

        $query = ProductionOrder::query()
            ->with(['preform.customer.area', 'line.pieces'])
            ->whereHas('preform')
            ->when($factoryView, fn (Builder $orders) => $orders->sent());

        $table = TableQuery::for($query, $request)
            ->search(fn (Builder $orders, string $term) => $orders->matching($term, $factoryView))
            ->sortable([
                'newest' => $factoryView ? 'sent_at' : 'created_at',
                'number' => fn (Builder $orders, string $direction) => $orders->orderBy(
                    Preform::query()->select('number')->whereColumn('preforms.id', 'production_orders.preform_id'),
                    $direction,
                ),
                'customer' => fn (Builder $orders, string $direction) => $orders->orderBy(
                    Customer::withTrashed()->select('search_name')
                        ->join('preforms', 'preforms.customer_id', '=', 'customers.id')
                        ->whereColumn('preforms.id', 'production_orders.preform_id'),
                    $direction,
                ),
                'model' => 'model_name',
                'delivery_date' => fn (Builder $orders, string $direction) => $orders->orderBy(
                    Preform::query()->select('delivery_date')->whereColumn('preforms.id', 'production_orders.preform_id'),
                    $direction,
                ),
            ], default: 'newest', direction: 'desc')
            ->filter('type', fn (Builder $orders, string $type) => $orders->where('type', $type), ProductionOrderType::values())
            ->dateRange('delivery_from', 'delivery_to', 'delivery_date', 'preform');

        if (! $factoryView) {
            $statuses = ProductionOrderStatus::values();

            if ($user->can(PermissionName::ProductionOrdersDelete->value)) {
                $statuses[] = 'deleted';
            }

            $table->filter('status', fn (Builder $orders, string $status) => match ($status) {
                ProductionOrderStatus::Draft->value => $orders->whereNull('sent_at')->whereNull('cancelled_at'),
                ProductionOrderStatus::Sent->value => $orders->whereNotNull('sent_at')->whereNull('cancelled_at'),
                ProductionOrderStatus::Cancelled->value => $orders->whereNotNull('cancelled_at'),
                default => $orders->onlyTrashed(),
            }, $statuses);
        }

        $resource = $factoryView ? FactoryProductionOrderResource::class : ProductionOrderResource::class;

        return Inertia::render('production-orders/index', [
            'orders' => $resource::collection($table->paginate()),
            'table' => $table->state(),
            'factory_view' => $factoryView,
        ]);
    }

    public function show(Request $request, ProductionOrder $order): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureVisible($order, $user);

        $order->load(['preform.customer.area', 'line.pieces', 'items.media', 'media', 'sender', 'creator', 'warehouseArrivedBy', 'warehouseDeliveredBy']);

        if ($user->seesFactoryViewOnly()) {
            return Inertia::render('production-orders/show', [
                'order' => new FactoryProductionOrderResource($order),
                'factory_view' => true,
            ]);
        }

        return Inertia::render('production-orders/show', [
            'order' => new ProductionOrderResource($order),
            'factory_view' => false,
            'activity' => Inertia::defer(fn () => ActivityResource::collection(ActivityHistory::forSubject($order, $user))),
        ]);
    }

    public function store(SaveProductionOrderRequest $request, Preform $preform): RedirectResponse
    {
        if (! $preform->isEditable()) {
            Toast::error('production_orders.errors.preform_read_only');

            return back();
        }

        $order = SaveProductionOrder::handle(
            null,
            $preform,
            $request->attributesForModel(),
            $request->items(),
            $request->images(),
            [],
            $request->user()?->id,
        );

        Toast::success('production_orders.toasts.created', ['name' => $order->model_name]);

        return back();
    }

    /**
     * One prefilled draft per preform line that doesn't have an order yet.
     */
    public function generate(Request $request, Preform $preform): RedirectResponse
    {
        if (! $preform->isEditable()) {
            Toast::error('production_orders.errors.preform_read_only');

            return back();
        }

        $created = GenerateProductionOrders::handle($preform, $request->user()?->id);

        if ($created === 0) {
            Toast::error('production_orders.errors.nothing_to_generate');

            return back();
        }

        Toast::success('production_orders.toasts.generated', ['count' => $created]);

        return back();
    }

    /**
     * Send every draft of a preform to the factory.
     */
    public function sendAll(Request $request, Preform $preform): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        // Under the preform's lock, so a double tap sends (and notifies) once.
        $drafts = DB::transaction(function () use ($preform, $user): ?Collection {
            if (! $preform->refreshLocked()->isEditable()) {
                return null;
            }

            $drafts = $preform->productionOrders()->whereNull('sent_at')->whereNull('cancelled_at')->get()
                ->filter(fn (ProductionOrder $order): bool => $this->markSent($order, $user))
                ->values();

            Notifier::productionOrdersSent($preform, $drafts, $user->id);

            return $drafts;
        });

        if ($drafts === null) {
            Toast::error('production_orders.errors.preform_read_only');

            return back();
        }

        Toast::success('production_orders.toasts.sent_all', ['count' => $drafts->count()]);

        return back();
    }

    public function update(SaveProductionOrderRequest $request, ProductionOrder $order): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureVisible($order, $user);

        if (! $order->isEditable()) {
            Toast::error('production_orders.errors.read_only');

            return back();
        }

        /** @var Preform $preform */
        $preform = $order->preform;

        SaveProductionOrder::handle(
            $order,
            $preform,
            $request->attributesForModel(),
            $request->items(),
            $request->images(),
            $request->removeImages(),
            $user->id,
        );

        Toast::success('production_orders.toasts.updated', ['name' => $order->model_name]);

        return back();
    }

    public function send(Request $request, ProductionOrder $order): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureVisible($order, $user);

        /** @var Preform $preform */
        $preform = $order->preform;

        $sent = DB::transaction(function () use ($order, $preform, $user): bool {
            $preform->refreshLocked();
            $order->refresh();

            if (! $order->isEditable() || ! $this->markSent($order, $user)) {
                return false;
            }

            Notifier::productionOrdersSent($preform, collect([$order]), $user->id);

            return true;
        });

        if (! $sent) {
            Toast::error('production_orders.errors.cannot_send');

            return back();
        }

        Toast::success('production_orders.toasts.sent', ['name' => $order->model_name]);

        return back();
    }

    /**
     * Cancel an order the factory already has. A reason is required.
     */
    public function cancel(CancelProductionOrderRequest $request, ProductionOrder $order): RedirectResponse
    {
        /** @var Preform $preform */
        $preform = $order->preform;

        // Under the preform's lock: a second tap finds it cancelled already,
        // and a delivered (archived) preform's orders stay as they are.
        $cancelled = DB::transaction(function () use ($request, $order, $preform): bool {
            $preform->refreshLocked();
            $order->refresh();

            if (! $order->canBeCancelled()) {
                return false;
            }

            CancelProductionOrder::handle($order, (string) $request->validated('reason'));
            Notifier::productionOrdersCancelled($preform, collect([$order]), $request->user()?->id);

            return true;
        });

        if (! $cancelled) {
            Toast::error('production_orders.errors.cannot_cancel');

            return back();
        }

        Toast::success('production_orders.toasts.cancelled', ['name' => $order->model_name]);

        return back();
    }

    public function destroy(Request $request, ProductionOrder $order): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureVisible($order, $user);

        if ($order->sent_at !== null) {
            Toast::error('production_orders.errors.sent_cannot_delete');

            return back();
        }

        if (! $order->preform?->isEditable()) {
            Toast::error('production_orders.errors.preform_read_only');

            return back();
        }

        $order->delete();

        Toast::success('production_orders.toasts.archived', ['name' => $order->model_name]);

        return to_route('production-orders.index');
    }

    /**
     * Only onto a preform that can still change, and never as a second live
     * order for a line that got a new one meanwhile.
     */
    public function restore(ProductionOrder $order): RedirectResponse
    {
        if (! $order->preform?->isEditable()) {
            Toast::error('production_orders.errors.preform_read_only');

            return back();
        }

        $lineTaken = $order->preform_line_id !== null && ProductionOrder::query()
            ->where('preform_line_id', $order->preform_line_id)
            ->whereKeyNot($order->id)
            ->whereNull('cancelled_at')
            ->exists();

        if ($lineTaken) {
            Toast::error('production_orders.errors.line_has_order');

            return back();
        }

        $order->restore();

        Toast::success('production_orders.toasts.restored', ['name' => $order->model_name]);

        return back();
    }

    public function forceDelete(ProductionOrder $order): RedirectResponse
    {
        if (! $order->trashed()) {
            Toast::error('common.archive_first');

            return back();
        }

        if ($order->hasLinkedData()) {
            Toast::error('production_orders.errors.has_linked_data');

            return back();
        }

        // One by one, so each row's photos are deleted with it (the database
        // cascade would skip the model events and leave the files).
        DB::transaction(function () use ($order): void {
            $order->items()->get()->each->delete();
            $order->forceDelete();
        });

        Toast::success('production_orders.toasts.deleted', ['name' => $order->model_name]);

        return to_route('production-orders.index', ['filter' => ['status' => 'deleted']]);
    }

    /**
     * Send a draft, only if it is still one: a second request never moves
     * `sent_at`, logs "sent" again or notifies the factory twice.
     */
    private function markSent(ProductionOrder $order, User $user): bool
    {
        $now = now();
        $updated = ProductionOrder::query()
            ->whereKey($order->id)
            ->whereNull('sent_at')
            ->whereNull('cancelled_at')
            ->update(['sent_at' => $now, 'sent_by' => $user->id]);

        if ($updated === 0) {
            return false;
        }

        $order->forceFill(['sent_at' => $now, 'sent_by' => $user->id])->syncOriginal();

        activity('production_orders')->performedOn($order)->event('sent')->log('sent');

        return true;
    }

    /**
     * The factory can't reach drafts, and nobody reaches the order of a deleted
     * preform. Soft-deleted orders are for those who may delete them.
     */
    private function ensureVisible(ProductionOrder $order, User $user): void
    {
        abort_if($order->preform === null, 404);
        abort_if($user->seesFactoryViewOnly() && $order->sent_at === null, 404);
        abort_if($order->trashed() && ! $user->can(PermissionName::ProductionOrdersDelete->value), 404);
    }
}
