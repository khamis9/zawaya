import type { TranslationKey } from '@/lib/i18n';
import type { Permission } from '@/lib/permissions';
import { PERMISSIONS } from '@/lib/permissions';

/** The module part of a permission (`customers` in `customers.view`). */
export type PermissionModule = Permission extends `${infer Module}.${string}`
    ? Module
    : never;

const moduleTitles: Record<PermissionModule, TranslationKey> = {
    preforms: 'modules.preforms.title',
    production_orders: 'modules.production_orders.title',
    showroom_orders: 'modules.showroom_orders.title',
    deliveries: 'modules.deliveries.title',
    warehouse: 'modules.warehouse.title',
    supplier_orders: 'modules.supplier_orders.title',
    supplier_items: 'modules.supplier_items.title',
    maintenance: 'modules.maintenance.title',
    customer_accounts: 'modules.customer_accounts.title',
    profits: 'modules.profits.title',
    cash_box: 'modules.cash_box.title',
    models: 'modules.models.title',
    showroom_display: 'modules.showroom_display.title',
    customers: 'modules.customers.title',
    suppliers: 'modules.suppliers.title',
    employees: 'modules.employees.title',
    users: 'modules.users.title',
    settings: 'modules.settings.title',
    areas: 'modules.areas.title',
    weekly_plan: 'modules.weekly_plan.title',
};

const actionLabels: Record<string, TranslationKey> = {
    view: 'permissions.view',
    create: 'permissions.create',
    update: 'permissions.update',
    delete: 'permissions.delete',
    view_cost: 'permissions.view_cost',
    manage: 'permissions.manage',
    cancel: 'permissions.cancel',
    send: 'permissions.send',
    regenerate: 'permissions.regenerate',
};

export function permissionModule(permission: Permission): PermissionModule {
    return permission.split('.')[0] as PermissionModule;
}

export function moduleTitleKey(module: PermissionModule): TranslationKey {
    return moduleTitles[module];
}

export function actionLabelKey(permission: Permission): TranslationKey {
    return actionLabels[permission.split('.')[1]] ?? 'permissions.manage';
}

export type PermissionGroup = {
    module: PermissionModule;
    permissions: Permission[];
};

/**
 * Permissions grouped by module, in the order of PERMISSIONS.
 */
export function groupPermissions(
    permissions: readonly Permission[] = PERMISSIONS,
): PermissionGroup[] {
    const groups = new Map<PermissionModule, Permission[]>();

    for (const permission of PERMISSIONS) {
        if (!permissions.includes(permission)) {
            continue;
        }

        const module = permissionModule(permission);
        groups.set(module, [...(groups.get(module) ?? []), permission]);
    }

    return [...groups].map(([module, list]) => ({
        module,
        permissions: list,
    }));
}
