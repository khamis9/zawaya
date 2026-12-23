<?php

namespace App\Http\Controllers;

use App\Actions\Catalog\SaveFurnitureModel;
use App\Enums\PermissionName;
use App\Http\Requests\SaveFurnitureModelRequest;
use App\Http\Resources\ActivityResource;
use App\Http\Resources\FurnitureModelResource;
use App\Http\Resources\ShowroomDisplayItemResource;
use App\Models\FurnitureModel;
use App\Support\ActivityHistory;
use App\Support\CatalogLists;
use App\Support\TableQuery;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Models & prices: the furniture catalog.
 */
class FurnitureModelController extends Controller
{
    public function index(Request $request): Response
    {
        $statuses = $request->user()?->can(PermissionName::ModelsDelete->value)
            ? ['active', 'inactive', 'archived']
            : ['active', 'inactive'];

        $table = TableQuery::for(FurnitureModel::query()->with(['media', 'pieces'])->withCount('pieces'), $request)
            ->search(fn (Builder $query, string $term) => $query->search($term))
            ->sortable([
                'name' => 'search_name',
                'category' => 'category',
                // The set price, or the sum of the piece prices for models sold by piece.
                ...($request->user()?->seesPrices() ? ['price' => fn (Builder $query, string $direction) => $query->orderByRaw(
                    'COALESCE(set_retail_price, (SELECT SUM(retail_price) FROM furniture_model_pieces WHERE furniture_model_pieces.furniture_model_id = furniture_models.id)) '
                    .($direction === 'desc' ? 'DESC' : 'ASC').' NULLS LAST',
                )] : []),
                'created' => 'created_at',
            ], default: 'name')
            ->filter('category', fn (Builder $query, string $category) => $query->where('category', $category), app(CatalogLists::class)->categoryKeys())
            ->filter('status', fn (Builder $query, string $status) => match ($status) {
                'active' => $query->where('is_active', true),
                'inactive' => $query->where('is_active', false),
                default => $query->onlyTrashed(),
            }, $statuses)
            ->perPage([12, 24, 48, 96], 24)
            ->views(['grid', 'table'], 'grid');

        return Inertia::render('models/index', [
            'models' => FurnitureModelResource::collection($table->paginate()),
            'table' => $table->state(),
        ]);
    }

    public function show(Request $request, FurnitureModel $model): Response
    {
        abort_if($model->trashed() && ! $request->user()?->can(PermissionName::ModelsDelete->value), 404);

        return Inertia::render('models/show', [
            'model' => new FurnitureModelResource($model->load(['pieces', 'media', 'creator'])),
            'display_items' => Inertia::defer(fn () => $request->user()?->can(PermissionName::ShowroomDisplayView->value)
                ? ShowroomDisplayItemResource::collection(
                    $model->displayItems()->with(['media', 'pieces', 'furnitureModel.media'])->latest('displayed_on')->latest('id')->get(),
                )
                : []),
            'activity' => Inertia::defer(fn () => ActivityResource::collection(ActivityHistory::forSubject($model, $request->user()))),
        ]);
    }

    public function store(SaveFurnitureModelRequest $request): RedirectResponse
    {
        $model = SaveFurnitureModel::handle(
            null,
            $request->attributesForModel(),
            $request->pieces(),
            $request->photo(),
            false,
            $request->canManageCost(),
            $request->user()?->id,
        );

        Toast::success('models.toasts.created', ['name' => $model->name]);
        Inertia::flash('saved', ['model' => (new FurnitureModelResource($model->load(['pieces', 'media'])))->resolve()]);

        return back();
    }

    public function update(SaveFurnitureModelRequest $request, FurnitureModel $model): RedirectResponse
    {
        $model = SaveFurnitureModel::handle(
            $model,
            $request->attributesForModel(),
            $request->pieces(),
            $request->photo(),
            $request->boolean('remove_photo'),
            $request->canManageCost(),
            $request->user()?->id,
        );

        Toast::success('models.toasts.updated', ['name' => $model->name]);
        Inertia::flash('saved', ['model' => (new FurnitureModelResource($model->load(['pieces', 'media'])))->resolve()]);

        return back();
    }

    /**
     * Archive (soft delete). To stop selling a model, mark it inactive instead.
     */
    public function destroy(FurnitureModel $model): RedirectResponse
    {
        $model->delete();

        Toast::success('models.toasts.archived', ['name' => $model->name]);

        return back();
    }

    public function restore(FurnitureModel $model): RedirectResponse
    {
        $model->restore();

        Toast::success('models.toasts.restored', ['name' => $model->name]);

        return back();
    }

    /**
     * Permanently delete an archived model that nothing refers to.
     */
    public function forceDelete(FurnitureModel $model): RedirectResponse
    {
        if (! $model->trashed()) {
            Toast::error('common.archive_first');

            return back();
        }

        if ($model->hasLinkedData()) {
            Toast::error('models.errors.has_linked_data');

            return back();
        }

        $model->forceDelete();

        Toast::success('models.toasts.deleted', ['name' => $model->name]);

        return to_route('models.index', ['filter' => ['status' => 'archived']]);
    }

    /**
     * Active models matching a name, for the model picker (JSON).
     */
    public function search(Request $request): AnonymousResourceCollection
    {
        return FurnitureModelResource::collection(
            FurnitureModel::query()
                ->with(['pieces', 'media'])
                ->where('is_active', true)
                ->search((string) $request->query('q', ''))
                ->orderBy('search_name')
                ->limit(12)
                ->get(),
        );
    }
}
