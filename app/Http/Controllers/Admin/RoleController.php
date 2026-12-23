<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateRolePermissionsRequest;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The fixed roles and their permission matrix. The admin role always holds
 * every permission and cannot be edited. Only an administrator edits the other
 * roles (the update route requires the admin role); anyone who may view users
 * sees the matrix read-only.
 */
class RoleController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $roles = Role::query()->with('permissions')->withCount('users')->get()->keyBy('name');

        return Inertia::render('admin/roles/index', [
            'roles' => array_map(fn (RoleName $roleName): array => [
                'id' => $roles[$roleName->value]->id ?? null,
                'name' => $roleName->value,
                'locked' => $roleName === RoleName::Admin,
                'users_count' => $roles[$roleName->value]->users_count ?? 0,
                'permissions' => $roleName === RoleName::Admin
                    ? PermissionName::values()
                    : ($roles[$roleName->value]?->permissions->pluck('name')->values()->all() ?? []),
            ], RoleName::cases()),
            'permissions' => PermissionName::values(),
            // The factory role can't hold these (they show money): the matrix disables them.
            'factory_forbidden' => PermissionName::forbiddenForFactory(),
            'editable' => $user->hasRole(RoleName::Admin->value),
        ]);
    }

    public function update(UpdateRolePermissionsRequest $request, Role $role): RedirectResponse
    {
        abort_if($role->name === RoleName::Admin->value, 403);

        $old = $role->permissions->pluck('name')->sort()->values()->all();
        $new = collect($request->permissions())->sort()->values()->all();

        $role->syncPermissions($new);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        if ($old !== $new) {
            activity('roles')
                ->performedOn($role)
                ->event('updated')
                ->withChanges(['attributes' => ['permissions' => $new], 'old' => ['permissions' => $old]])
                ->log('permissions_updated');
        }

        Toast::success('roles.toasts.updated', ['role' => __('roles.'.$role->name)]);

        return back();
    }
}
