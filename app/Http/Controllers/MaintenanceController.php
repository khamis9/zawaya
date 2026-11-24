<?php

namespace App\Http\Controllers;

use App\Actions\Maintenance\ChangeMaintenanceStatus;
use App\Actions\Maintenance\SaveMaintenanceRequest;
use App\Enums\PermissionName;
use App\Http\Requests\ChangeMaintenanceStatusRequest;
use App\Http\Requests\SaveMaintenanceRequestRequest;
use App\Http\Resources\ActivityResource;
use App\Http\Resources\AreaResource;
use App\Http\Resources\MaintenanceRequestResource;
use App\Models\Area;
use App\Models\MaintenanceRequest;
use App\Support\ActivityHistory;
use App\Support\MaintenanceLog;
use App\Support\Notifier;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * After-sales maintenance (الصيانة). A request belongs to a customer and can
 * point at their original preform. There is no cost: repairs are free.
 * "Delete" archives a request entered by mistake; only an admin deletes it
 * for good.
 */
class MaintenanceController extends Controller
{
    public function index(Request $request): Response
    {
        $table = MaintenanceLog::table($request, $this->canDelete($request));

        return Inertia::render('maintenance/index', [
            'requests' => MaintenanceRequestResource::collection($table->paginate()),
            'table' => $table->state(),
            'areas' => fn () => AreaResource::collection(Area::query()->orderBy('search_name')->get()),
        ]);
    }

    public function show(Request $request, MaintenanceRequest $maintenance): Response
    {
        abort_if($maintenance->trashed() && ! $this->canDelete($request), 404);

        $maintenance->load(['customer.area', 'preform', 'creator', 'media']);

        return Inertia::render('maintenance/show', [
            'maintenance' => new MaintenanceRequestResource($maintenance),
            'activity' => Inertia::defer(fn () => ActivityResource::collection(ActivityHistory::forSubject($maintenance))),
        ]);
    }

    public function store(SaveMaintenanceRequestRequest $request): RedirectResponse
    {
        $maintenance = SaveMaintenanceRequest::handle(null, $request->attributesForModel(), $request->images(), [], $request->user()?->id);
        Notifier::maintenanceRequested($maintenance, $request->user()?->id);

        Toast::success('maintenance.toasts.created', ['name' => $maintenance->customer->name]);

        return back();
    }

    public function update(SaveMaintenanceRequestRequest $request, MaintenanceRequest $maintenance): RedirectResponse
    {
        if (! $maintenance->isEditable()) {
            Toast::error('maintenance.errors.read_only');

            return back();
        }

        SaveMaintenanceRequest::handle($maintenance, $request->attributesForModel(), $request->images(), $request->removeImages(), $request->user()?->id);

        Toast::success('maintenance.toasts.updated', ['name' => $maintenance->customer->name]);

        return back();
    }

    /**
     * Schedule a visit, finish, cancel or reopen.
     */
    public function status(ChangeMaintenanceStatusRequest $request, MaintenanceRequest $maintenance): RedirectResponse
    {
        $status = $request->status();

        ChangeMaintenanceStatus::handle($maintenance, $status, $request->statusDate(), $request->note());

        Toast::success('maintenance.toasts.'.$status->value, ['name' => $maintenance->customer->name]);

        return back();
    }

    public function destroy(MaintenanceRequest $maintenance): RedirectResponse
    {
        $maintenance->delete();

        Toast::success('maintenance.toasts.archived', ['name' => $maintenance->customer->name]);

        return back();
    }

    public function restore(MaintenanceRequest $maintenance): RedirectResponse
    {
        $maintenance->restore();

        Toast::success('maintenance.toasts.restored', ['name' => $maintenance->customer->name]);

        return back();
    }

    public function forceDelete(MaintenanceRequest $maintenance): RedirectResponse
    {
        if (! $maintenance->trashed()) {
            Toast::error('common.archive_first');

            return back();
        }

        if ($maintenance->hasLinkedData()) {
            Toast::error('maintenance.errors.has_linked_data');

            return back();
        }

        $maintenance->forceDelete();

        Toast::success('maintenance.toasts.deleted', ['name' => $maintenance->customer->name]);

        return to_route('maintenance.index', ['filter' => ['status' => 'archived']]);
    }

    private function canDelete(Request $request): bool
    {
        return (bool) $request->user()?->can(PermissionName::MaintenanceDelete->value);
    }
}
