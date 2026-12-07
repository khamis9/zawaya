<?php

namespace App\Http\Controllers;

use App\Actions\Media\SyncImages;
use App\Enums\PermissionName;
use App\Http\Requests\SaveEmployeeRequest;
use App\Http\Resources\ActivityResource;
use App\Http\Resources\EmployeeResource;
use App\Models\Employee;
use App\Support\ActivityHistory;
use App\Support\CashBox;
use App\Support\TableQuery;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeController extends Controller
{
    public function index(Request $request): Response
    {
        $table = TableQuery::for(Employee::query()->with('media'), $request)
            ->search(fn (Builder $query, string $term) => $query->search($term))
            ->sortable([
                'name' => 'search_name',
                'status' => 'is_active',
                'created' => 'created_at',
            ], default: 'name')
            ->filter('status', fn (Builder $query, string $status) => match ($status) {
                'active' => $query->where('is_active', true),
                'inactive' => $query->where('is_active', false),
                default => $query->onlyTrashed(),
            }, ['active', 'inactive', ...($request->user()?->can(PermissionName::EmployeesManage->value) ? ['archived'] : [])]);

        return Inertia::render('employees/index', [
            'employees' => EmployeeResource::collection($table->paginate()),
            'table' => $table->state(),
        ]);
    }

    public function show(Request $request, Employee $employee): Response
    {
        abort_if($employee->trashed() && ! $request->user()?->can(PermissionName::EmployeesManage->value), 404);

        return Inertia::render('employees/show', [
            'employee' => fn () => new EmployeeResource($employee->load(['creator', 'media'])),
            // Advances (سلفة) are cash box figures: only for people who may see the box.
            'advances' => fn () => $request->user()?->can(PermissionName::CashBoxView->value) ? CashBox::advances($employee->id)->reverse()->values()->all() : null,
            'activity' => Inertia::defer(fn () => ActivityResource::collection(ActivityHistory::forSubject($employee, $request->user()))),
        ]);
    }

    public function store(SaveEmployeeRequest $request): RedirectResponse
    {
        $employee = new Employee($request->attributesForModel());
        $employee->created_by = $request->user()?->id;

        DB::transaction(function () use ($employee, $request): void {
            $employee->save();
            SyncImages::handle($employee, $request->photos(), []);
        });

        Toast::success('employees.toasts.created', ['name' => $employee->full_name]);

        return back();
    }

    public function update(SaveEmployeeRequest $request, Employee $employee): RedirectResponse
    {
        DB::transaction(function () use ($employee, $request): void {
            $employee->update($request->attributesForModel());
            $change = SyncImages::handle($employee, $request->photos(), $request->removals());

            if ($change !== null) {
                activity('employees')
                    ->performedOn($employee)
                    ->event('updated')
                    ->withChanges(['attributes' => ['images' => $change['new']], 'old' => ['images' => $change['old']]])
                    ->log('updated');
            }
        });

        Toast::success('employees.toasts.updated', ['name' => $employee->full_name]);

        return back();
    }

    /**
     * Archive (soft delete). Prefer marking an employee who left as inactive.
     */
    public function destroy(Employee $employee): RedirectResponse
    {
        $employee->delete();

        Toast::success('employees.toasts.archived', ['name' => $employee->full_name]);

        return back();
    }

    public function restore(Employee $employee): RedirectResponse
    {
        $employee->restore();

        Toast::success('employees.toasts.restored', ['name' => $employee->full_name]);

        return back();
    }
}
