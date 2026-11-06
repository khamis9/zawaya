<?php

namespace App\Http\Controllers;

use App\Enums\PermissionName;
use App\Enums\ProductCategory;
use App\Http\Requests\SaveSupplierRequest;
use App\Http\Resources\ActivityResource;
use App\Http\Resources\SupplierResource;
use App\Models\Supplier;
use App\Support\ActivityHistory;
use App\Support\TableQuery;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends Controller
{
    public function index(Request $request): Response
    {
        $statuses = $request->user()?->can(PermissionName::SuppliersDelete->value)
            ? ['active', 'inactive', 'archived']
            : ['active', 'inactive'];

        $table = TableQuery::for(Supplier::query()->with('area'), $request)
            ->search(fn (Builder $query, string $term) => $query->search($term))
            ->sortable([
                'name' => 'search_name',
                'contact' => 'contact_person',
                'status' => 'is_active',
                'created' => 'created_at',
            ], default: 'name')
            ->filter('category', fn (Builder $query, string $category) => $query->whereJsonContains('categories', $category), ProductCategory::values())
            ->filter('status', fn (Builder $query, string $status) => match ($status) {
                'active' => $query->where('is_active', true),
                'inactive' => $query->where('is_active', false),
                default => $query->onlyTrashed(),
            }, $statuses);

        return Inertia::render('suppliers/index', [
            'suppliers' => SupplierResource::collection($table->paginate()),
            'table' => $table->state(),
        ]);
    }

    public function show(Request $request, Supplier $supplier): Response
    {
        abort_if($supplier->trashed() && ! $request->user()?->can(PermissionName::SuppliersDelete->value), 404);

        return Inertia::render('suppliers/show', [
            'supplier' => new SupplierResource($supplier->load(['area', 'creator'])),
            'activity' => Inertia::defer(fn () => ActivityResource::collection(ActivityHistory::forSubject($supplier))),
        ]);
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
