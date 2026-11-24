<?php

namespace App\Http\Controllers;

use App\Enums\CustomerType;
use App\Enums\PermissionName;
use App\Http\Requests\SaveCustomerRequest;
use App\Http\Resources\AccountResource;
use App\Http\Resources\ActivityResource;
use App\Http\Resources\AreaResource;
use App\Http\Resources\CustomerResource;
use App\Http\Resources\MaintenanceRequestResource;
use App\Http\Resources\PreformResource;
use App\Http\Resources\ShowroomDisplayItemResource;
use App\Models\Area;
use App\Models\Customer;
use App\Support\ActivityHistory;
use App\Support\CustomerLedger;
use App\Support\Phone;
use App\Support\TableQuery;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(Request $request): Response
    {
        $table = TableQuery::for(Customer::query()->with('area'), $request)
            ->search(fn (Builder $query, string $term) => $query->search($term))
            ->sortable([
                'name' => 'search_name',
                'area' => /** @param 'asc'|'desc' $direction */ fn (Builder $query, string $direction) => $query->orderBy(
                    Area::query()->select('search_name')->whereColumn('areas.id', 'customers.area_id'),
                    $direction,
                ),
                'type' => 'type',
                'created' => 'created_at',
            ], default: 'created', direction: 'desc')
            ->filter('type', fn (Builder $query, string $type) => $query->where('type', $type), CustomerType::values())
            ->filter('area', fn (Builder $query, string $area) => $query->where('area_id', (int) $area), $this->areaIds());

        if ($request->user()?->can(PermissionName::CustomersDelete->value)) {
            $table->filter('status', fn (Builder $query) => $query->onlyTrashed(), ['archived']);
        }

        return Inertia::render('customers/index', [
            'customers' => CustomerResource::collection($table->paginate()),
            'table' => $table->state(),
            'areas' => fn () => AreaResource::collection(Area::query()->orderBy('search_name')->get()),
        ]);
    }

    public function show(Request $request, Customer $customer): Response
    {
        abort_if($customer->trashed() && ! $request->user()?->can(PermissionName::CustomersDelete->value), 404);

        return Inertia::render('customers/show', [
            'customer' => new CustomerResource($customer->load(['area', 'creator'])),
            'preforms' => Inertia::defer(fn () => $request->user()?->can(PermissionName::PreformsView->value)
                ? PreformResource::collection($customer->preforms()->with('seller')->withPaid()->latest('number')->limit(100)->get())
                : []),
            // After-sales requests from this customer.
            'maintenance' => Inertia::defer(fn () => $request->user()?->can(PermissionName::MaintenanceView->value)
                ? MaintenanceRequestResource::collection($customer->maintenanceRequests()->with(['customer.area', 'preform', 'media'])->latest('requested_on')->latest('id')->limit(100)->get())
                : []),
            // Showroom display pieces this customer bought off the floor.
            'display_items' => Inertia::defer(fn () => $request->user()?->can(PermissionName::ShowroomDisplayView->value)
                ? ShowroomDisplayItemResource::collection($customer->soldDisplayItems()->with(['media', 'pieces', 'furnitureModel.media', 'soldCustomer', 'soldPreform'])->latest('status_changed_on')->latest('id')->limit(100)->get())
                : []),
            'activity' => Inertia::defer(fn () => ActivityResource::collection(ActivityHistory::forSubject($customer))),
            // The Account tab, only for people who may see customer accounts.
            ...($request->user()?->can(PermissionName::CustomerAccountsView->value)
                ? ['account' => Inertia::defer(fn () => new AccountResource(CustomerLedger::for($customer)))]
                : []),
        ]);
    }

    public function store(SaveCustomerRequest $request): RedirectResponse
    {
        $customer = new Customer($request->attributesForModel());
        $customer->created_by = $request->user()?->id;
        $customer->save();

        Toast::success('customers.toasts.created', ['name' => $customer->name]);
        Inertia::flash('saved', ['customer' => (new CustomerResource($customer->load('area')))->resolve()]);

        return back();
    }

    public function update(SaveCustomerRequest $request, Customer $customer): RedirectResponse
    {
        $customer->update($request->attributesForModel());

        Toast::success('customers.toasts.updated', ['name' => $customer->name]);
        Inertia::flash('saved', ['customer' => (new CustomerResource($customer->load('area')))->resolve()]);

        return back();
    }

    /**
     * Archive (soft delete). Archived customers can be restored by an admin.
     */
    public function destroy(Customer $customer): RedirectResponse
    {
        $customer->delete();

        Toast::success('customers.toasts.archived', ['name' => $customer->name]);

        return back();
    }

    /**
     * Bring an archived customer back and open their page. With `?stay=1`
     * (the customer picker) the current page stays and the customer comes
     * back in the `saved` flash so the picker can select them.
     */
    public function restore(Request $request, Customer $customer): RedirectResponse
    {
        $customer->restore();

        Toast::success('customers.toasts.restored', ['name' => $customer->name]);

        if ($request->boolean('stay')) {
            Inertia::flash('saved', ['customer' => (new CustomerResource($customer->load('area')))->resolve()]);

            return back();
        }

        return to_route('customers.show', $customer);
    }

    /**
     * Permanently delete an archived customer that no records depend on.
     */
    public function forceDelete(Customer $customer): RedirectResponse
    {
        if (! $customer->trashed()) {
            Toast::error('common.archive_first');

            return back();
        }

        if ($customer->hasLinkedData()) {
            Toast::error('customers.errors.has_linked_data');

            return back();
        }

        $customer->forceDelete();

        Toast::success('customers.toasts.deleted', ['name' => $customer->name]);

        return to_route('customers.index', ['filter' => ['status' => 'archived']]);
    }

    /**
     * Customers matching a name or phone, for the customer picker (JSON).
     */
    public function search(Request $request): AnonymousResourceCollection
    {
        $term = (string) $request->query('q', '');

        return CustomerResource::collection(
            Customer::query()
                ->with('area')
                ->search($term)
                ->when($term === '', fn (Builder $query) => $query->latest())
                ->orderBy('search_name')
                ->limit(10)
                ->get(),
        );
    }

    /**
     * Other customers already using a phone number (JSON), for the duplicate warning.
     */
    public function phoneCheck(Request $request): JsonResponse
    {
        $phone = Phone::normalize((string) $request->query('phone', ''));
        $ignore = $request->integer('ignore') ?: null;

        $matches = Phone::isValid($phone)
            ? SaveCustomerRequest::customersWithPhone($phone, $ignore)->limit(5)->get(['id', 'name', 'deleted_at'])
            : collect();

        $user = $request->user();
        $canSeeArchived = (bool) $user?->can(PermissionName::CustomersDelete->value);
        $canRestore = $canSeeArchived || (bool) $user?->can(PermissionName::CustomersCreate->value);

        return response()->json([
            'matches' => $matches->map(fn (Customer $customer): array => [
                'id' => $customer->id,
                'name' => $customer->name,
                'archived' => $customer->trashed(),
                // Archived customers can only be opened by those who may archive them.
                'url' => ! $customer->trashed() || $canSeeArchived ? route('customers.show', $customer) : null,
                'can_restore' => $customer->trashed() && $canRestore,
            ])->values(),
        ]);
    }

    /**
     * @return list<string>
     */
    private function areaIds(): array
    {
        return array_values(Area::query()->pluck('id')->map(fn (int $id): string => (string) $id)->all());
    }
}
