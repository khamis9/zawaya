/**
 * Mirrors App\Enums\PermissionName and App\Enums\RoleName.
 * Keep in sync with the PHP enums (enforced by PermissionParityTest).
 */
export const PERMISSIONS = [
    'preforms.view',
    'preforms.create',
    'preforms.update',
    'preforms.delete',
    'production_orders.view',
    'production_orders.create',
    'production_orders.update',
    'production_orders.delete',
    'showroom_orders.view',
    'showroom_orders.create',
    'showroom_orders.update',
    'showroom_orders.delete',
    'deliveries.view',
    'deliveries.create',
    'deliveries.update',
    'deliveries.delete',
    'warehouse.view',
    'warehouse.create',
    'warehouse.update',
    'warehouse.delete',
    'supplier_orders.view',
    'supplier_orders.create',
    'supplier_orders.update',
    'supplier_orders.delete',
    'maintenance.view',
    'maintenance.create',
    'maintenance.update',
    'maintenance.delete',
    'customer_accounts.view',
    'customer_accounts.create',
    'customer_accounts.update',
    'customer_accounts.delete',
    'models.view',
    'models.create',
    'models.update',
    'models.delete',
    'models.view_cost',
    'customers.view',
    'customers.create',
    'customers.update',
    'customers.delete',
    'suppliers.view',
    'suppliers.create',
    'suppliers.update',
    'suppliers.delete',
    'users.view',
    'users.create',
    'users.update',
    'users.delete',
    'settings.manage',
    'areas.create',
] as const;

export type Permission = (typeof PERMISSIONS)[number];

export const ROLES = ['admin', 'sales', 'accounting', 'factory'] as const;

export type RoleName = (typeof ROLES)[number];
