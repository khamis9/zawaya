<?php

namespace App\Enums;

/**
 * Every permission in the application, named `module.action`.
 *
 * Keep in sync with resources/js/lib/permissions.ts (enforced by PermissionParityTest).
 */
enum PermissionName: string
{
    case PreformsView = 'preforms.view';
    case PreformsCreate = 'preforms.create';
    case PreformsUpdate = 'preforms.update';
    case PreformsDelete = 'preforms.delete';
    case PreformsCancel = 'preforms.cancel';

    case ProductionOrdersView = 'production_orders.view';
    case ProductionOrdersCreate = 'production_orders.create';
    case ProductionOrdersUpdate = 'production_orders.update';
    case ProductionOrdersDelete = 'production_orders.delete';
    case ProductionOrdersSend = 'production_orders.send';

    case ShowroomOrdersView = 'showroom_orders.view';
    case ShowroomOrdersCreate = 'showroom_orders.create';
    case ShowroomOrdersUpdate = 'showroom_orders.update';
    case ShowroomOrdersDelete = 'showroom_orders.delete';

    case DeliveriesView = 'deliveries.view';
    case DeliveriesCreate = 'deliveries.create';
    case DeliveriesUpdate = 'deliveries.update';
    case DeliveriesDelete = 'deliveries.delete';

    case WarehouseView = 'warehouse.view';
    case WarehouseCreate = 'warehouse.create';
    case WarehouseUpdate = 'warehouse.update';
    case WarehouseDelete = 'warehouse.delete';

    case SupplierOrdersView = 'supplier_orders.view';
    case SupplierOrdersCreate = 'supplier_orders.create';
    case SupplierOrdersUpdate = 'supplier_orders.update';
    case SupplierOrdersDelete = 'supplier_orders.delete';

    case SupplierItemsView = 'supplier_items.view';
    case SupplierItemsCreate = 'supplier_items.create';
    case SupplierItemsUpdate = 'supplier_items.update';
    case SupplierItemsDelete = 'supplier_items.delete';

    case MaintenanceView = 'maintenance.view';
    case MaintenanceCreate = 'maintenance.create';
    case MaintenanceUpdate = 'maintenance.update';
    case MaintenanceDelete = 'maintenance.delete';

    case CustomerAccountsView = 'customer_accounts.view';
    case CustomerAccountsCreate = 'customer_accounts.create';
    case CustomerAccountsUpdate = 'customer_accounts.update';
    case CustomerAccountsDelete = 'customer_accounts.delete';

    case ProfitsView = 'profits.view';

    case ModelsView = 'models.view';
    case ModelsCreate = 'models.create';
    case ModelsUpdate = 'models.update';
    case ModelsDelete = 'models.delete';
    case ModelsViewCost = 'models.view_cost';

    case ShowroomDisplayView = 'showroom_display.view';
    case ShowroomDisplayCreate = 'showroom_display.create';
    case ShowroomDisplayUpdate = 'showroom_display.update';
    case ShowroomDisplayDelete = 'showroom_display.delete';

    case CustomersView = 'customers.view';
    case CustomersCreate = 'customers.create';
    case CustomersUpdate = 'customers.update';
    case CustomersDelete = 'customers.delete';

    case SuppliersView = 'suppliers.view';
    case SuppliersCreate = 'suppliers.create';
    case SuppliersUpdate = 'suppliers.update';
    case SuppliersDelete = 'suppliers.delete';

    case EmployeesView = 'employees.view';
    case EmployeesManage = 'employees.manage';

    case CashBoxView = 'cash_box.view';
    case CashBoxManage = 'cash_box.manage';

    case UsersView = 'users.view';
    case UsersCreate = 'users.create';
    case UsersUpdate = 'users.update';
    case UsersDelete = 'users.delete';

    case SettingsManage = 'settings.manage';

    case AreasCreate = 'areas.create';

    case WeeklyPlanRegenerate = 'weekly_plan.regenerate';

    /**
     * All permission names as plain strings.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $permission): string => $permission->value, self::cases());
    }

    /**
     * Permissions that open a page or a field with money (prices, costs,
     * totals, balances), or a form with prices. The factory role can never hold
     * them, whatever an administrator tries in the roles matrix. `models.view`
     * is not here: the factory opens the catalog, but never sees a price in it
     * (`User::seesPrices()`).
     *
     * @return list<string>
     */
    public static function forbiddenForFactory(): array
    {
        return array_values(array_filter(
            self::values(),
            fn (string $name): bool => in_array($name, [self::ModelsCreate->value, self::ModelsUpdate->value, self::ModelsDelete->value, self::ModelsViewCost->value, self::ProfitsView->value], true)
                || preg_match('/^(preforms|customer_accounts|supplier_orders|supplier_items|suppliers|cash_box|employees)\./', $name) === 1,
        ));
    }
}
