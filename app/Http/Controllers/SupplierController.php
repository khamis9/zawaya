<?php

namespace App\Http\Controllers;

use App\Enums\PermissionName;
use App\Http\Requests\SaveSupplierRequest;
use App\Http\Resources\ActivityResource;
use App\Http\Resources\SupplierAccountResource;
use App\Http\Resources\SupplierItemResource;
use App\Http\Resources\SupplierResource;
use App\Models\Supplier;
use App\Support\ActivityHistory;
use App\Support\CatalogLists;
use App\Support\SupplierBalances;
use App\Support\SupplierLedger;
use App\Support\TableQuery;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends Controller
{
    public function index(Request $request): Response
    {
        $statuses = $request->user()?->can(PermissionName::SuppliersDelete->value)
            ? ['active', 'inactive', 'archived']
            : ['active', 'inactive'];

        $withBalance = (bool) $request->user()?->can(PermissionName::SupplierOrdersView->value);
        $query = Supplier::query()->with('area');

        if ($withBalance) {
            SupplierBalances::apply($query);
        }

        $table = TableQuery::for($query, $request)
            ->search(fn (Builder $query, string $term) => $query->search($term))
            ->sortable([
                'name' => 'search_name',
                'contact' => 'contact_person',
                'status' => 'is_active',
                'created' => 'created_at',
                // Only offered with the column (an unknown sort key is ignored).
                ...($withBalance ? ['balance' => fn (Builder $query, string $direction) => $query->orderByRaw(SupplierBalances::BALANCE.' '.($direction === 'desc' ? 'DESC' : 'ASC'))] : []),
            ], default: 'name')
            ->filter('category', fn (Builder $query, string $category) => $query->whereJsonContains('categories', $category), app(CatalogLists::class)->categoryKeys())
            ->filter('status', fn (Builder $query, string $status) => match ($status) {
                'active' => $query->where('is_active', true),
                'inactive' => $query->where('is_active', false),
                default => $query->onlyTrashed(),
            }, $statuses)
            // Suppliers we owe money (the dashboard's "Owed to suppliers"); needs the balance join.
            ->filter('balance', fn (Builder $query, string $balance) => $query->whereRaw(SupplierBalances::BALANCE.' > 0'), $withBalance ? ['owing'] : []);

        return Inertia::render('suppliers/index', [
            'suppliers' => SupplierResource::collection($table->paginate()),
            'table' => $table->state(),
        ]);
    }

    public function show(Request $request, Supplier $supplier): Response
    {
        abort_if($supplier->trashed() && ! $request->user()?->can(PermissionName::SuppliersDelete->value), 404);

        $user = $request->user();
        $seesOrders = (bool) $user?->can(PermissionName::SupplierOrdersView->value);

        return Inertia::render('suppliers/show', [
            // Closures, so loading the deferred activity doesn't rebuild the ledger.
            'supplier' => fn () => new SupplierResource($supplier->load(['area', 'creator'])),
            // Orders, payments and the ledger (with prices): supplier_orders.view only.
            'account' => fn () => $seesOrders ? new SupplierAccountResource(SupplierLedger::for($supplier)) : null,
            // Their catalog, active first; null for people without supplier_items.view.
            'items' => fn () => $user?->can(PermissionName::SupplierItemsView->value)
                ? SupplierItemResource::collection($supplier->items()->with(['supplier', 'media'])->orderByRaw('archived_at is not null')->orderBy('search_name')->get())
                : null,
            'activity' => Inertia::defer(fn () => ActivityResource::collection(ActivityHistory::forSupplier($supplier, $seesOrders))),
        ]);
    }

    /**
     * Active suppliers matching a name or phone, for the supplier picker (JSON).
     */
    public function search(Request $request): AnonymousResourceCollection
    {
        $term = (string) $request->query('q', '');

        return SupplierResource::collection(
            Supplier::query()
                ->where('is_active', true)
                ->search($term)
                ->orderBy('search_name')
                ->limit(10)
                ->get(),
        );
    }

    public function store(SaveSupplierRequest $request): RedirectResponse
    {
        $supplier = new Supplier($request->attributesForModel());
        $supplier->created_by = $request->user()?->id;
        $supplier->save();

        Toast::success('suppliers.toasts.created', ['name' => $supplier->name]);
        Inertia::flash('saved', ['supplier' => (new SupplierResource($supplier->load('area')))->resolve()]);

        return back();
    }

    public function update(SaveSupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($request->attributesForModel());

        Toast::success('suppliers.toasts.updated', ['name' => $supplier->name]);
        Inertia::flash('saved', ['supplier' => (new SupplierResource($supplier->load('area')))->resolve()]);

        return back();
    }

    /**
     * Archive (soft delete). Prefer deactivating suppliers you no longer use.
     */
    public function destroy(Supplier $supplier): RedirectResponse
    {
        $supplier->delete();

        Toast::success('suppliers.toasts.archived', ['name' => $supplier->name]);

        return back();
    }

    public function restore(Supplier $supplier): RedirectResponse
    {
        $supplier->restore();

        Toast::success('suppliers.toasts.restored', ['name' => $supplier->name]);

        return back();
    }

    /**
     * Permanently delete an archived supplier that no records depend on.
     */
    public function forceDelete(Supplier $supplier): RedirectResponse
    {
        if (! $supplier->trashed()) {
            Toast::error('common.archive_first');

            return back();
        }

        if ($supplier->hasLinkedData()) {
            Toast::error('suppliers.errors.has_linked_data');

            return back();
        }

        $supplier->forceDelete();

        Toast::success('suppliers.toasts.deleted', ['name' => $supplier->name]);

        return to_route('suppliers.index', ['filter' => ['status' => 'archived']]);
    }
}
