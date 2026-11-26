<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Users\GuardAdministrators;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ResetUserPasswordRequest;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Http\Resources\ActivityResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\ActivityHistory;
use App\Support\PasswordRules;
use App\Support\SearchText;
use App\Support\TableQuery;
use App\Support\Toast;
use App\Support\UserSessions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $table = TableQuery::for(User::query()->with(['roles', 'passwordChangedBy']), $request)
            ->search(function (Builder $query, string $term): void {
                $like = '%'.SearchText::escapeLike($term).'%';
                $digits = (string) preg_replace('/\D+/', '', $term);

                $query->where(fn (Builder $query) => $query
                    ->whereLike('name', $like)
                    ->orWhereLike('email', $like)
                    ->when(strlen($digits) >= 3, fn (Builder $query) => $query->orWhereLike('phone', '%'.$digits.'%')));
            })
            ->sortable([
                'name' => 'name',
                'email' => 'email',
                'last_login' => 'last_login_at',
                'created' => 'created_at',
                'password_changed' => 'password_changed_at',
            ], default: 'name')
            ->columns(['password_changed'])
            ->filter('role', fn (Builder $query, string $role) => $query->role($role), array_map(fn (RoleName $role) => $role->value, RoleName::cases()))
            ->filter('status', fn (Builder $query, string $status) => match ($status) {
                'active' => $query->where('is_active', true),
                'inactive' => $query->where('is_active', false),
                default => $query->onlyTrashed(),
            }, ['active', 'inactive', 'archived']);

        return Inertia::render('admin/users/index', [
            'users' => UserResource::collection($table->paginate()),
            'table' => $table->state(),
            'password_rules' => PasswordRules::describe(),
        ]);
    }

    public function show(Request $request, User $user): Response
    {
        $user->load(['roles', 'passwordChangedBy']);

        return Inertia::render('admin/users/show', [
            'user' => new UserResource($user),
            'permissions' => $user->isAdmin()
                ? PermissionName::values()
                : $user->getAllPermissions()->pluck('name')->values()->all(),
            'password_rules' => PasswordRules::describe(),
            // Permanent deletion is offered only for an archived account that
            // nothing records (forceDelete checks again).
            'can_purge' => $user->trashed() && (bool) $request->user()?->isAdmin() && ! $user->hasLinkedData(),
            'activity' => Inertia::defer(fn () => ActivityResource::collection(ActivityHistory::involving($user, $request->user()))),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        GuardAdministrators::ensureCanAssign($actor, $request->role());

        $user = DB::transaction(function () use ($request, $actor): User {
            $user = new User($request->profile());
            $user->setPassword((string) $request->validated('password'), $actor)->save();
            $user->forceFill(['email_verified_at' => now()])->saveQuietly();
            $user->assignRole($request->role());

            return $user;
        });

        Toast::success('users.toasts.created', ['name' => $user->name]);
        Inertia::flash('saved', ['user' => (new UserResource($user->load(['roles', 'passwordChangedBy'])))->resolve()]);

        return back();
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $role = $request->role();
        $profile = $request->profile();

        GuardAdministrators::ensureCanUpdate($actor, $user, $role, $profile['is_active']);

        DB::transaction(function () use ($user, $role, $profile): void {
            $wasActive = $user->is_active;
            $previousRole = $user->primaryRole();

            $user->update($profile);

            if ($previousRole !== $role) {
                $user->syncRoles([$role]);

                activity('users')
                    ->performedOn($user)
                    ->event('updated')
                    ->withChanges(['attributes' => ['role' => $role->value], 'old' => ['role' => $previousRole?->value]])
                    ->log('updated');
            }

            if ($wasActive && ! $user->is_active) {
                UserSessions::invalidate($user);
            }
        });

        Toast::success('users.toasts.updated', ['name' => $user->name]);
        Inertia::flash('saved', ['user' => (new UserResource($user->load(['roles', 'passwordChangedBy'])))->resolve()]);

        return back();
    }

    /**
     * Set a new password typed or generated by the admin (there is no email in
     * Zawaya) and sign the user out everywhere. It is only ever stored hashed,
     * so it can't be shown again.
     */
    public function resetPassword(ResetUserPasswordRequest $request, User $user): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if ($actor->is($user)) {
            throw ValidationException::withMessages(['password' => __('users.errors.self_password')]);
        }

        GuardAdministrators::ensureCanManage($actor, $user, 'password');

        $user->setPassword((string) $request->validated('password'), $actor)->saveQuietly();
        UserSessions::invalidate($user);

        activity('users')->performedOn($user)->event('password_reset')->log('password_reset');

        Toast::success('users.toasts.password_reset', ['name' => $user->name]);

        return back();
    }

    /**
     * Archive (soft delete) the account. It can be restored, or permanently deleted
     * once archived if nothing records what its owner did.
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        GuardAdministrators::ensureCanArchive($actor, $user);

        UserSessions::invalidate($user);
        $user->delete();

        Toast::success('users.toasts.archived', ['name' => $user->name]);

        return to_route('admin.users.index');
    }

    public function restore(Request $request, User $user): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        GuardAdministrators::ensureCanManage($actor, $user, 'user');

        $user->restore();

        Toast::success('users.toasts.restored', ['name' => $user->name]);

        return back();
    }

    public function forceDelete(User $user): RedirectResponse
    {
        if (! $user->trashed()) {
            Toast::error('common.archive_first');

            return back();
        }

        if ($user->hasLinkedData()) {
            Toast::error('users.errors.has_linked_data');

            return back();
        }

        // Their bell and their devices have no foreign key to go with them.
        $user->syncRoles([]);
        $user->notifications()->delete();
        $user->pushSubscriptions()->delete();
        $user->forceDelete();

        Toast::success('users.toasts.deleted', ['name' => $user->name]);

        return to_route('admin.users.index', ['filter' => ['status' => 'archived']]);
    }
}
