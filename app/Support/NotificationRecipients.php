<?php

namespace App\Support;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\WeeklyPlanSection;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who receives a notification: chosen by permission, never by role name, and
 * never the person whose action caused it. Only active, non-archived users.
 */
final class NotificationRecipients
{
    /**
     * Active users holding the permission (admins hold every permission).
     *
     * @return Collection<int, User>
     */
    public static function withPermission(PermissionName $permission, ?int $exceptUserId = null): Collection
    {
        return self::active($exceptUserId)
            ->where(function (Builder $query) use ($permission): void {
                $query->permission($permission->value)
                    ->orWhereHas('roles', fn (Builder $roles) => $roles->where('name', RoleName::Admin->value));
            })
            ->get();
    }

    /**
     * Users who only get the factory's view of production orders (the factory).
     *
     * @return Collection<int, User>
     */
    public static function factoryViewers(?int $exceptUserId = null): Collection
    {
        return self::withPermission(PermissionName::ProductionOrdersView, $exceptUserId)
            ->filter(fn (User $user): bool => $user->seesFactoryViewOnly())
            ->values();
    }

    /**
     * Users with the permission who get the showroom's view (preform pages,
     * not just the factory's orders).
     *
     * @return Collection<int, User>
     */
    public static function showroomViewers(PermissionName $permission, ?int $exceptUserId = null): Collection
    {
        return self::withPermission($permission, $exceptUserId)
            ->reject(fn (User $user): bool => $user->seesFactoryViewOnly())
            ->values();
    }

    /**
     * Users who have at least one section in the weekly plan.
     *
     * @return Collection<int, User>
     */
    public static function weeklyPlanReaders(?int $exceptUserId = null): Collection
    {
        return self::active($exceptUserId)->get()
            ->filter(fn (User $user): bool => WeeklyPlanSection::visibleTo($user) !== [])
            ->values();
    }

    /**
     * @return Builder<User>
     */
    private static function active(?int $exceptUserId): Builder
    {
        return User::query()
            ->with(['roles.permissions', 'permissions'])
            ->where('is_active', true)
            ->when($exceptUserId !== null, fn (Builder $query) => $query->whereKeyNot($exceptUserId));
    }
}
