<?php

namespace App\Http\Controllers;

use App\Actions\Catalog\ChangeDisplayItemStatus;
use App\Actions\Catalog\SaveShowroomDisplayItem;
use App\Enums\DisplayStatus;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Http\Requests\SaveShowroomDisplayItemRequest;
use App\Http\Requests\UpdateDisplayStatusRequest;
use App\Http\Resources\ActivityResource;
use App\Http\Resources\FurnitureModelResource;
use App\Http\Resources\ShowroomDisplayItemResource;
use App\Models\FurnitureModel;
use App\Models\ShowroomDisplayItem;
use App\Support\ActivityHistory;
use App\Support\CatalogLists;
use App\Support\SearchText;
use App\Support\TableQuery;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Showroom display: what is physically on the showroom floor, in which
 * colour and at what price.
 */
class ShowroomDisplayController extends Controller
{
    public function index(Request $request): Response
    {
        $statuses = [...DisplayStatus::values(), 'all'];

        if ($request->user()?->can(PermissionName::ShowroomDisplayDelete->value)) {
            $statuses[] = 'archived';
        }

        $table = TableQuery::for(ShowroomDisplayItem::query()->with(['media', 'pieces.furnitureModel', 'furnitureModel.media', 'supplierItem.supplier', 'soldCustomer', 'stockItem']), $request)
            ->search(function (Builder $query, string $term): void {
                $query->where(fn (Builder $query) => $query
                    ->whereHas('furnitureModel', fn (Builder $model) => $model->search($term))
                    ->orWhereHas('supplierItem', fn (Builder $item) => $item->where('supplier_items.search_name', 'like', '%'.SearchText::escapeLike(SearchText::normalize($term)).'%'))
                    ->orWhereLike('item_name', '%'.SearchText::escapeLike($term).'%')
                    ->orWhereLike('color', '%'.SearchText::escapeLike($term).'%'));
            })
            ->sortable([
                'displayed' => 'displayed_on',
                'model' => fn (Builder $query, string $direction) => $query->orderBy(
                    FurnitureModel::withTrashed()->select('search_name')->whereColumn('furniture_models.id', 'showroom_display_items.furniture_model_id'),
                    $direction,
                ),
                // The factory role can't sort by price (an unknown key is ignored).
                ...($request->user()?->hasRole(RoleName::Factory->value) ? [] : ['price' => 'price']),
                'status' => 'status',
            ], default: 'displayed', direction: 'desc')
            ->filter('status', fn (Builder $query, string $status) => match ($status) {
                'all' => $query,
                'archived' => $query->onlyTrashed(),
                default => $query->where('status', $status),
            }, $statuses, default: DisplayStatus::OnDisplay->value, searchDefault: 'all')
            ->filter('category', fn (Builder $query, string $category) => $query->whereHas(
                'furnitureModel',
                fn (Builder $model) => $model->where('category', $category),
            ), app(CatalogLists::class)->categoryKeys())
            ->perPage([12, 24, 48, 96], 24)
            ->views(['grid', 'table'], 'grid');

        return Inertia::render('showroom-display/index', [
            'items' => ShowroomDisplayItemResource::collection($table->paginate()),
            'table' => $table->state(),
        ]);
    }

    public function show(Request $request, ShowroomDisplayItem $item): Response
    {
        abort_if($item->trashed() && ! $request->user()?->can(PermissionName::ShowroomDisplayDelete->value), 404);

        $item->load(['media', 'pieces.furnitureModel', 'furnitureModel.media', 'furnitureModel.pieces', 'supplierItem.supplier', 'creator', 'soldCustomer', 'soldPreform', 'stockItem']);

        return Inertia::render('showroom-display/show', [
            'item' => new ShowroomDisplayItemResource($item),
            // The model with its pieces, for the edit form (none for a supplier's item).
            'model' => $item->furnitureModel === null ? null : new FurnitureModelResource($item->furnitureModel),
            'activity' => Inertia::defer(fn () => ActivityResource::collection(ActivityHistory::forSubject($item, $request->user()))),
        ]);
    }

    public function store(SaveShowroomDisplayItemRequest $request): RedirectResponse
    {
        $item = SaveShowroomDisplayItem::handle(
            null,
            $request->attributesForModel(),
            $request->pieces(),
            $request->photo(),
            false,
            $request->user()?->id,
        );

        Toast::success('showroom_display.toasts.created', ['name' => $item->displayName()]);

        return back();
    }

    public function update(SaveShowroomDisplayItemRequest $request, ShowroomDisplayItem $item): RedirectResponse
    {
        $item = SaveShowroomDisplayItem::handle(
            $item,
            $request->attributesForModel(),
            $request->pieces(),
            $request->photo(),
            $request->boolean('remove_photo'),
            $request->user()?->id,
        );

        Toast::success('showroom_display.toasts.updated', ['name' => $item->displayName()]);

        return back();
    }

    /**
     * Mark as sold (to a customer), move to the warehouse (which makes a
     * ready-stock item), or put back on display from a date.
     */
    public function status(UpdateDisplayStatusRequest $request, ShowroomDisplayItem $item): RedirectResponse
    {
        $status = $request->status();

        ChangeDisplayItemStatus::handle($item, $status, (string) $request->validated('date'), $request->customerId(), $request->preformId(), $request->user()?->id, $request->saleChannel(), $request->quantity());

        Toast::success('showroom_display.toasts.'.$status->value, ['name' => $item->displayName()]);

        return back();
    }

    /**
     * Archive (soft delete). Sold or removed items normally stay as they are.
     */
    public function destroy(ShowroomDisplayItem $item): RedirectResponse
    {
        $item->delete();

        Toast::success('showroom_display.toasts.archived', ['name' => $item->displayName()]);

        return back();
    }

    public function restore(ShowroomDisplayItem $item): RedirectResponse
    {
        $item->restore();

        Toast::success('showroom_display.toasts.restored', ['name' => $item->displayName()]);

        return back();
    }

    public function forceDelete(ShowroomDisplayItem $item): RedirectResponse
    {
        if (! $item->trashed()) {
            Toast::error('common.archive_first');

            return back();
        }

        if ($item->hasLinkedData()) {
            Toast::error('showroom_display.errors.has_linked_data');

            return back();
        }

        $item->forceDelete();

        Toast::success('showroom_display.toasts.deleted', ['name' => $item->displayName()]);

        return to_route('showroom-display.index', ['filter' => ['status' => 'archived']]);
    }
}
