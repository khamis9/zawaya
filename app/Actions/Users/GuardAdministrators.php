<?php

namespace App\Actions\Users;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Safety rules for managing accounts:
 * - an admin can't deactivate, demote or archive their own account;
 * - there must always be at least one active administrator;
 * - only an administrator manages administrator accounts or hands out the
 *   role, even when someone else holds user management through the matrix.
 */
class GuardAdministrators
{
    /**
     * @throws ValidationException
     */
    public static function ensureCanUpdate(User $actor, User $target, RoleName $role, bool $isActive): void
    {
        if ($actor->is($target)) {
            if (! $isActive) {
                throw ValidationException::withMessages(['is_active' => __('users.errors.self_deactivate')]);
            }

            if ($target->isAdmin() && $role !== RoleName::Admin) {
                throw ValidationException::withMessages(['role' => __('users.errors.self_demote')]);
            }
        }

        $losesAdmin = $role !== RoleName::Admin || ! $isActive;

        if ($losesAdmin && self::isLastActiveAdmin($target)) {
            throw ValidationException::withMessages([
                $role !== RoleName::Admin ? 'role' : 'is_active' => __('users.errors.last_admin'),
            ]);
        }

        self::ensureCanManage($actor, $target, 'role');
        self::ensureCanAssign($actor, $role);
    }

    /**
     * @throws ValidationException
     */
    public static function ensureCanArchive(User $actor, User $target): void
    {
        if ($actor->is($target)) {
            throw ValidationException::withMessages(['user' => __('users.errors.self_archive')]);
        }

        if (self::isLastActiveAdmin($target)) {
            throw ValidationException::withMessages(['user' => __('users.errors.last_admin')]);
        }

        self::ensureCanManage($actor, $target, 'user');
    }

    /**
     * Anything done to an administrator's account is for administrators only.
     *
     * @throws ValidationException
     */
    public static function ensureCanManage(User $actor, User $target, string $field): void
    {
        if (! self::mayManage($actor, $target)) {
            throw ValidationException::withMessages([$field => __('users.errors.admin_only')]);
        }
    }

    /**
     * Only an administrator gives someone the administrator role.
     *
     * @throws ValidationException
     */
    public static function ensureCanAssign(User $actor, RoleName $role): void
    {
        if ($role === RoleName::Admin && ! $actor->isAdmin()) {
            throw ValidationException::withMessages(['role' => __('users.errors.admin_only')]);
        }
    }

    public static function mayManage(User $actor, User $target): bool
    {
        return $actor->isAdmin() || ! $target->isAdmin();
    }

    /**
     * Whether the user is currently an active admin and no other active admin exists.
     */
    public static function isLastActiveAdmin(User $user): bool
    {
        if (! $user->is_active || ! $user->isAdmin()) {
            return false;
        }

        return User::query()->activeAdmins()->whereKeyNot($user->id)->doesntExist();
    }
}
