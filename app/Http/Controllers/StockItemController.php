<?php

namespace App\Http\Controllers;

use App\Actions\Catalog\PutStockInShowroom;
use App\Actions\Catalog\ReturnStockToShowroom;
use App\Actions\Warehouse\ChangeStockStatus;
use App\Actions\Warehouse\SaveStockItem;
use App\Enums\PermissionName;
use App\Http\Requests\ChangeStockStatusRequest;
use App\Http\Requests\PutInShowroomRequest;
use App\Http\Requests\ReturnToShowroomRequest;
use App\Http\Requests\SaveStockItemRequest;
use App\Http\Resources\ActivityResource;
use App\Http\Resources\StockItemResource;
use App\Models\StockItem;
use App\Support\ActivityHistory;
use App\Support\StockLog;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The warehouse's second tab: ready stock, finished goods kept for nobody in
 * particular. An item is in stock, sold (optionally to a preform) or removed;
 * "Delete" archives it, and only an admin deletes it for good.
 */
class StockItemController extends Controller
{
    public function index(Request $request): Response
    {
        $table = StockLog::table($request, $this->canDelete($request));

        return Inertia::render('warehouse/stock/index', [
            'items' => StockItemResource::collection($table->paginate()),
            'table' => $table->state(),
            'units_in_stock' => StockLog::unitsInStock(),
            'totals' => StockLog::totals($request->user()),
            'customers' => StockLog::customerOptions(),
        ]);
    }

    public function show(Request $request, StockItem $item): Response
    {
        abort_if($item->trashed() && ! $this->canDelete($request), 404);

        $item->load(['media', 'pieces', 'customer', 'preform', 'furnitureModel.media', 'soldPreform.customer', 'creator', 'showroomDisplayItem.furnitureModel', 'showroomDisplayItem.supplierItem']);

        return Inertia::render('warehouse/stock/show', [
            'item' => new StockItemResource($item),
            'activity' => Inertia::defer(fn () => ActivityResource::collection(ActivityHistory::forSubject($item, $request->user()))),
        ]);
    }

    public function store(SaveStockItemRequest $request): RedirectResponse
    {
        $item = SaveStockItem::handle(null, $request->attributesForModel(), $request->pieces(), $request->images(), [], $request->user()?->id);

        Toast::success('warehouse.stock.toasts.created', ['name' => $item->name]);

        return back();
    }

    public function update(SaveStockItemRequest $request, StockItem $item): RedirectResponse
    {
        $item = SaveStockItem::handle($item, $request->attributesForModel(), $request->pieces(), $request->images(), $request->removeImages(), $request->user()?->id);

        Toast::success('warehouse.stock.toasts.updated', ['name' => $item->name]);

        return back();
    }

    /**
     * Sold (with the preform, if known), removed, or back in stock.
     */
    public function status(ChangeStockStatusRequest $request, StockItem $item): RedirectResponse
    {
        $status = $request->status();

        ChangeStockStatus::handle($item, $status, (string) $request->validated('date'), $request->preformId(), $request->note(), $request->quantity());

        Toast::success('warehouse.stock.toasts.'.$status->value, ['name' => $item->name]);

        return back();
    }

    /**
     * Stock that came from the showroom floor goes back on display, and the
     * stock item is marked removed. Needs permission over both sides.
     */
    public function returnToShowroom(ReturnToShowroomRequest $request, StockItem $item): RedirectResponse
    {
        abort_unless($request->user()?->can(PermissionName::ShowroomDisplayUpdate->value), 403);

        $display = $item->showroomDisplayItem;

        if ($display === null) {
            throw ValidationException::withMessages(['status' => __('warehouse.stock.errors.cannot_return')]);
        }

        ReturnStockToShowroom::handle($item, $display, (string) $request->validated('date'), $request->note());

        Toast::success('warehouse.stock.toasts.returned', ['name' => $item->name]);

        return back();
    }

    /**
     * Put some of this stock on the showroom floor as a new display item, and
     * open it. Needs permission over both sides.
     */
    public function putInShowroom(PutInShowroomRequest $request, StockItem $item): RedirectResponse
    {
        abort_unless($request->user()?->can(PermissionName::ShowroomDisplayCreate->value), 403);

        $display = PutStockInShowroom::handle($item, (string) $request->validated('date'), (string) $request->validated('price'), $request->quantity(), $request->user()->id);

        Toast::success('warehouse.stock.toasts.put_in_showroom', ['name' => $item->name]);

        return to_route('showroom-display.show', $display);
    }

    /**
     * Archive (soft delete). Items normally stay as sold or removed instead.
     */
    public function destroy(StockItem $item): RedirectResponse
    {
        $item->delete();

        Toast::success('warehouse.stock.toasts.archived', ['name' => $item->name]);

        return back();
    }

    public function restore(StockItem $item): RedirectResponse
    {
        $item->restore();

        Toast::success('warehouse.stock.toasts.restored', ['name' => $item->name]);

        return back();
    }

    public function forceDelete(StockItem $item): RedirectResponse
    {
        if (! $item->trashed()) {
            Toast::error('common.archive_first');

            return back();
        }

        if ($item->hasLinkedData()) {
            Toast::error('warehouse.stock.errors.has_linked_data');

            return back();
        }

        $item->forceDelete();

        Toast::success('warehouse.stock.toasts.deleted', ['name' => $item->name]);

        return to_route('warehouse.stock.index', ['filter' => ['status' => 'archived']]);
    }

    private function canDelete(Request $request): bool
    {
        return (bool) $request->user()?->can(PermissionName::WarehouseDelete->value);
    }
}
