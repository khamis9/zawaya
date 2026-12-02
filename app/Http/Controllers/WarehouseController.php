<?php

namespace App\Http\Controllers;

use App\Actions\Warehouse\ChangeWarehouseState;
use App\Http\Requests\ChangeWarehouseStateRequest;
use App\Http\Resources\AreaResource;
use App\Http\Resources\WarehouseOrderResource;
use App\Models\Area;
use App\Models\ProductionOrder;
use App\Models\SupplierOrder;
use App\Models\User;
use App\Models\WarehouseEntry;
use App\Support\Toast;
use App\Support\WarehouseOrderLog;
use App\Support\WarehouseStates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The warehouse's first tab: customer orders (form 07), one row per order. The
 * goods of a production order, or of a supplier order for a preform, arrive in
 * the warehouse, are delivered to the customer from it, or are delivered
 * directly. The same actions sit at the top of the order's own page. Ready
 * stock has its own controller.
 *
 * The factory may view this page, so what it sends is a whitelist without
 * prices, payments or phone numbers (WarehouseOrderResource), and it never
 * gets supplier orders.
 */
class WarehouseController extends Controller
{
    public const array ACTIONS = ['arrive', 'deliver', 'deliver-directly'];

    public function index(Request $request): Response
    {
        $table = WarehouseOrderLog::table($request);
        $orders = $table->paginate();
        WarehouseEntry::loadOrders($orders->items());
        $factoryView = (bool) $request->user()?->seesFactoryViewOnly();

        return Inertia::render('warehouse/index', [
            'orders' => WarehouseOrderResource::collection($orders),
            'table' => $table->state(),
            'summary' => [
                'in_warehouse' => WarehouseOrderLog::inWarehouseCount($factoryView),
                'ready' => WarehouseOrderLog::readyCount(),
                ...WarehouseOrderLog::waiting($factoryView),
            ],
            'areas' => fn () => AreaResource::collection(Area::query()->orderBy('search_name')->get()),
        ]);
    }

    /**
     * Arrived at the warehouse, delivered to the customer or delivered
     * directly, for a production order. The toast offers Undo.
     */
    public function productionOrder(ChangeWarehouseStateRequest $request, ProductionOrder $order, string $action): RedirectResponse
    {
        return $this->change($request, $order, $action, route('warehouse.production-orders.undo', $order, absolute: false));
    }

    public function undoProductionOrder(Request $request, ProductionOrder $order): RedirectResponse
    {
        return $this->undo($request, $order);
    }

    /**
     * The same for a supplier order linked to a preform. Whoever may receive
     * supplier orders can press these, so the permission is checked here.
     */
    public function supplierOrder(ChangeWarehouseStateRequest $request, SupplierOrder $order, string $action): RedirectResponse
    {
        return $this->change($request, $order, $action, route('warehouse.supplier-orders.undo', $order, absolute: false));
    }

    public function undoSupplierOrder(Request $request, SupplierOrder $order): RedirectResponse
    {
        return $this->undo($request, $order);
    }

    private function change(ChangeWarehouseStateRequest $request, ProductionOrder|SupplierOrder $order, string $action, string $undoUrl): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(in_array($action, self::ACTIONS, true) && WarehouseStates::canChange($user, $order), 403);

        match ($action) {
            'arrive' => ChangeWarehouseState::arrive($order, $request->stateDate(), $request->note(), $user),
            'deliver' => ChangeWarehouseState::deliver($order, $request->stateDate(), $request->note(), $user),
            default => ChangeWarehouseState::deliverDirectly($order, $request->stateDate(), $request->note(), $user),
        };

        Toast::success('warehouse.toasts.'.str_replace('-', '_', $action), ['number' => $order->preform?->displayNumber() ?? ''], action: [
            'label' => __('common.undo'),
            'url' => $undoUrl,
            'method' => 'delete',
        ]);

        return back();
    }

    private function undo(Request $request, ProductionOrder|SupplierOrder $order): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(WarehouseStates::canChange($user, $order), 403);

        ChangeWarehouseState::undo($order, $user);

        Toast::success('warehouse.toasts.undone', ['number' => $order->preform?->displayNumber() ?? '']);

        return back();
    }
}
