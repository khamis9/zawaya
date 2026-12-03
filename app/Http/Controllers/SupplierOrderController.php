<?php

namespace App\Http\Controllers;

use App\Actions\SupplierOrders\ChangeSupplierOrderStatus;
use App\Actions\SupplierOrders\SaveSupplierOrder;
use App\Enums\PermissionName;
use App\Http\Requests\CancelSupplierOrderRequest;
use App\Http\Requests\ReceiveSupplierOrderRequest;
use App\Http\Requests\SaveSupplierOrderRequest;
use App\Http\Resources\ActivityResource;
use App\Http\Resources\SupplierOrderResource;
use App\Models\Preform;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\User;
use App\Support\ActivityHistory;
use App\Support\Notifier;
use App\Support\SupplierOrderLog;
use App\Support\SupplierOrderWhatsApp;
use App\Support\SupplierPrefill;
use App\Support\Toast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Orders placed with outside suppliers (طلبيات الموردين). Prices are only ever
 * sent here, to people with supplier_orders.view; sales sees status and dates
 * on the preform page instead. The status rules live in ChangeSupplierOrderStatus.
 */
class SupplierOrderController extends Controller
{
    public function index(Request $request): Response
    {
        $table = SupplierOrderLog::table($request, $this->canDelete($request));

        return Inertia::render('supplier-orders/index', [
            'orders' => SupplierOrderResource::collection($table->paginate()),
            'table' => $table->state(),
            'suppliers' => fn () => Supplier::withTrashed()->orderBy('search_name')->get(['id', 'name']),
        ]);
    }

    public function show(Request $request, SupplierOrder $order): Response
    {
        abort_if($order->trashed() && ! $this->canDelete($request), 404);

        /** @var User $user */
        $user = $request->user();
        $order->load(['supplier', 'customer', 'preform', 'lines.media', 'lines.supplierItem', 'creator', 'sender']);

        return Inertia::render('supplier-orders/show', [
            'order' => new SupplierOrderResource($order),
            'whatsapp_url' => fn () => $order->isCancelled() || $order->trashed() ? null : SupplierOrderWhatsApp::url($order),
            'activity' => Inertia::defer(fn () => ActivityResource::collection(ActivityHistory::forSubject($order, $user))),
        ]);
    }

    public function store(SaveSupplierOrderRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $order = SaveSupplierOrder::handle(null, $request->attributesForModel(), $request->lines(), $user);

        Toast::success('supplier_orders.toasts.created', ['number' => $order->displayNumber()]);
        Inertia::flash('saved', ['order' => (new SupplierOrderResource($order))->resolve()]);

        return back();
    }

    public function update(SaveSupplierOrderRequest $request, SupplierOrder $order): RedirectResponse
    {
        if (! $order->isEditable()) {
            Toast::error('supplier_orders.errors.read_only');

            return back();
        }

        /** @var User $user */
        $user = $request->user();
        SaveSupplierOrder::handle($order, $request->attributesForModel(), $request->lines(), $user);

        Toast::success('supplier_orders.toasts.updated', ['number' => $order->displayNumber()]);

        return back();
    }

    public function received(ReceiveSupplierOrderRequest $request, SupplierOrder $order): RedirectResponse
    {
        ChangeSupplierOrderStatus::receive($order, $request->receivedOn(), $request->user());
        Notifier::supplierGoodsArrived($order, $request->user()?->id);

        Toast::success('supplier_orders.toasts.received', ['number' => $order->displayNumber()]);

        return back();
    }

    /**
     * Back to "ordered": the goods hadn't really arrived.
     */
    public function reopen(SupplierOrder $order): RedirectResponse
    {
        ChangeSupplierOrderStatus::undoReceipt($order);

        Toast::success('supplier_orders.toasts.reopened', ['number' => $order->displayNumber()]);

        return back();
    }

    public function cancel(CancelSupplierOrderRequest $request, SupplierOrder $order): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        ChangeSupplierOrderStatus::cancel($order, $request->reason(), $user);

        Toast::success('supplier_orders.toasts.cancelled', ['number' => $order->displayNumber()]);

        return back();
    }

    /**
     * Confirmed by the person who sent it on WhatsApp.
     */
    public function sent(Request $request, SupplierOrder $order): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        ChangeSupplierOrderStatus::markSent($order, $user);

        Toast::success('supplier_orders.toasts.sent', ['number' => $order->displayNumber()]);

        return back();
    }

    public function undoSent(SupplierOrder $order): RedirectResponse
    {
        ChangeSupplierOrderStatus::undoSent($order);

        Toast::success('supplier_orders.toasts.sending_undone', ['number' => $order->displayNumber()]);

        return back();
    }

    /**
     * The lines of a preform, to start order lines from (the order form's select).
     */
    public function preformLines(Preform $preform): JsonResponse
    {
        $preform->load(['lines.pieces', 'lines.media', 'lines.supplierOrderLines.order']);

        return response()->json(SupplierPrefill::for($preform));
    }

    /**
     * Hide an order entered by mistake. There is no permanent delete.
     */
    public function destroy(SupplierOrder $order): RedirectResponse
    {
        ChangeSupplierOrderStatus::delete($order);

        Toast::success('supplier_orders.toasts.deleted', ['number' => $order->displayNumber()]);

        return to_route('supplier-orders.index');
    }

    public function restore(SupplierOrder $order): RedirectResponse
    {
        ChangeSupplierOrderStatus::restore($order);

        Toast::success('supplier_orders.toasts.restored', ['number' => $order->displayNumber()]);

        return back();
    }

    private function canDelete(Request $request): bool
    {
        return (bool) $request->user()?->can(PermissionName::SupplierOrdersDelete->value);
    }
}
