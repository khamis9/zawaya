<?php

namespace App\Http\Controllers;

use App\Actions\Warehouse\ReceiveInWarehouse;
use App\Http\Requests\ReceiveInWarehouseRequest;
use App\Http\Resources\AreaResource;
use App\Http\Resources\WarehouseOrderResource;
use App\Models\Area;
use App\Models\Preform;
use App\Models\User;
use App\Support\Toast;
use App\Support\WarehouseOrderLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The warehouse's first tab: customer orders (form 07). Every active preform
 * is listed with whether its goods have arrived; "Received in warehouse" is
 * recorded here and on the preform page. Ready stock has its own controller.
 *
 * The factory may view this page, so what it sends is a whitelist without
 * prices, payments or phone numbers (WarehouseOrderResource).
 */
class WarehouseController extends Controller
{
    public function index(Request $request): Response
    {
        $table = WarehouseOrderLog::table($request);

        return Inertia::render('warehouse/index', [
            'orders' => WarehouseOrderResource::collection($table->paginate()),
            'table' => $table->state(),
            'summary' => [
                'in_warehouse' => WarehouseOrderLog::inWarehouseCount(),
                ...WarehouseOrderLog::waiting(),
            ],
            'areas' => fn () => AreaResource::collection(Area::query()->orderBy('search_name')->get()),
        ]);
    }

    /**
     * Record (or change) the arrival of a preform's goods. The toast offers Undo.
     */
    public function receive(ReceiveInWarehouseRequest $request, Preform $preform): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        ReceiveInWarehouse::handle($preform, $request->receivedOn(), $request->note(), $user);

        Toast::success('warehouse.toasts.received', ['number' => $preform->displayNumber()], action: [
            'label' => __('common.undo'),
            'url' => route('warehouse.receipt.undo', $preform, absolute: false),
            'method' => 'delete',
        ]);

        return back();
    }

    public function undo(Request $request, Preform $preform): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        ReceiveInWarehouse::undo($preform, $user);

        Toast::success('warehouse.toasts.undone', ['number' => $preform->displayNumber()]);

        return back();
    }
}
