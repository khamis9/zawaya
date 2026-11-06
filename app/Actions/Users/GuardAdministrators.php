<?php

namespace App\Actions\Users;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Safety rules for managing accounts:
 * - an admin can't deactivate, demote or archive their own account;
 * - there must always be at least one active administrator.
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
