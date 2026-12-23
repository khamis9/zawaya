import { usePage } from '@inertiajs/react';
import { useCallback } from 'react';
import type { Permission, RoleName } from '@/lib/permissions';
import type { User } from '@/types';

export type UseAuthReturn = {
    user: User | null;
    roles: RoleName[];
    can: (permission: Permission) => boolean;
    hasRole: (role: RoleName) => boolean;
    /** Catalog prices: `models.view`, never for the Factory role (it opens the catalog without prices). */
    seesPrices: boolean;
};

/**
 * The signed-in user and permission helpers for showing or hiding UI.
 *
 * This only decides what to display; every route is also authorized on the server.
 */
export function useAuth(): UseAuthReturn {
    const { auth } = usePage().props;

    const can = useCallback(
        (permission: Permission): boolean =>
            auth.permissions.includes(permission),
        [auth.permissions],
    );

    const hasRole = useCallback(
        (role: RoleName): boolean => auth.roles.includes(role),
        [auth.roles],
    );

    const seesPrices = can('models.view') && !auth.roles.includes('factory');

    return { user: auth.user, roles: auth.roles, can, hasRole, seesPrices };
}

/**
 * The signed-in user on pages behind the `auth` middleware.
 */
export function useAuthenticatedUser(): User {
    const { user } = useAuth();

    if (user === null) {
        throw new Error('useAuthenticatedUser() requires a signed-in user.');
    }

    return user;
}
