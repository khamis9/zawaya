<?php

namespace App\Http\Controllers;

use App\Actions\Catalog\AddSupplierItemToShowroom;
use App\Actions\SupplierItems\SaveSupplierItem;
use App\Enums\PermissionName;
use App\Http\Requests\SaveSupplierItemRequest;
use App\Http\Resources\SupplierItemResource;
use App\Models\Supplier;
use App\Models\SupplierItem;
use App\Models\User;
use App\Support\CatalogLists;
use App\Support\TableQuery;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Suppliers' catalogs: what each supplier sells us. "Archive" stops an item
 * being offered; only an admin deletes one for good, and never one that was
 * ordered.
 */
class SupplierItemController extends Controller
{
    public function index(Request $request): Response
    {
        $canArchive = (bool) $request->user()?->can(PermissionName::SupplierItemsDelete->value);

        $table = TableQuery::for(SupplierItem::query()->with(['supplier', 'media']), $request)
            ->search(fn (Builder $query, string $term) => $query->search($term))
            ->sortable([
                'name' => 'search_name',
                'supplier' => fn (Builder $query, string $direction) => $query->orderBy(
                    Supplier::withTrashed()->select('search_name')->whereColumn('suppliers.id', 'supplier_items.supplier_id'),
                    $direction,
                ),
                'created' => 'created_at',
            ], default: 'name')
            ->filter('supplier', fn (Builder $query, string $supplier) => $query->where('supplier_id', (int) $supplier))
            ->filter('category', fn (Builder $query, string $category) => $query->where('category', $category), app(CatalogLists::class)->categoryKeys())
            ->filter('status', fn (Builder $query, string $status) => match ($status) {
                'archived' => $query->whereNotNull('archived_at'),
                'all' => $query,
                default => $query->whereNull('archived_at'),
            }, $canArchive ? ['active', 'archived', 'all'] : ['active'], default: 'active', searchDefault: $canArchive ? 'all' : 'active')
            ->perPage([12, 24, 48, 96], 24)
            ->views(['grid', 'table'], 'grid');

        return Inertia::render('supplier-items/index', [
            'items' => SupplierItemResource::collection($table->paginate()),
            'table' => $table->state(),
            'suppliers' => fn () => Supplier::withTrashed()->orderBy('search_name')->get(['id', 'name']),
        ]);
    }

    /**
     * The item picker: active items only, optionally one supplier's.
     */
    public function search(Request $request): JsonResponse
    {
        $items = SupplierItem::query()
            ->active()
            ->with(['supplier', 'media'])
            ->when($request->integer('supplier_id') > 0, fn (Builder $query) => $query->where('supplier_id', $request->integer('supplier_id')))
            ->when($request->filled('q'), fn (Builder $query) => $query->search((string) $request->query('q')))
            ->orderBy('search_name')
            ->limit(10)
            ->get();

        return response()->json(SupplierItemResource::collection($items));
    }

    public function store(SaveSupplierItemRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $item = SaveSupplierItem::handle(null, $request->attributesForModel(), $request->photos(), [], $user);

        Toast::success('supplier_items.toasts.created', ['name' => $item->name]);

        return back();
    }

    public function update(SaveSupplierItemRequest $request, SupplierItem $supplier_item): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        SaveSupplierItem::handle($supplier_item, $request->attributesForModel(), $request->photos(), $request->removals(), $user);

        Toast::success('supplier_items.toasts.updated', ['name' => $supplier_item->name]);

        return back();
    }

    /**
     * Put the item on the showroom floor as a full set, priced at its retail price.
     */
    public function addToShowroom(Request $request, SupplierItem $supplier_item): RedirectResponse
    {
        if ($supplier_item->isArchived()) {
            Toast::error('supplier_items.errors.archived_for_showroom');

            return back();
        }

        AddSupplierItemToShowroom::handle($supplier_item, $request->user()?->id);

        Toast::success('supplier_items.toasts.added_to_showroom', ['name' => $supplier_item->name]);

        return back();
    }

    public function archive(SupplierItem $supplier_item): RedirectResponse
    {
        $this->setArchived($supplier_item, true);

        Toast::success('supplier_items.toasts.archived', ['name' => $supplier_item->name]);

        return back();
    }

    public function restore(SupplierItem $supplier_item): RedirectResponse
    {
        $this->setArchived($supplier_item, false);

        Toast::success('supplier_items.toasts.restored', ['name' => $supplier_item->name]);

        return back();
    }

    public function forceDelete(SupplierItem $supplier_item): RedirectResponse
    {
        if (! $supplier_item->isArchived()) {
            Toast::error('common.archive_first');

            return back();
        }

        if ($supplier_item->hasLinkedData()) {
            Toast::error('supplier_items.errors.has_linked_data');

            return back();
        }

        $name = $supplier_item->name;
        $supplier_item->delete();

        Toast::success('supplier_items.toasts.deleted', ['name' => $name]);

        return back();
    }

    private function setArchived(SupplierItem $item, bool $archived): void
    {
        if ($item->isArchived() === $archived) {
            return;
        }

        $item->forceFill(['archived_at' => $archived ? now() : null])->save();

        activity('supplier_items')
            ->performedOn($item)
            ->event($archived ? 'deleted' : 'restored')
            ->log($archived ? 'deleted' : 'restored');
    }
}
