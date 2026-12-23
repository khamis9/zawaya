<?php

namespace App\Enums;

enum RoleName: string
{
    case Admin = 'admin';
    case Sales = 'sales';
    case Accounting = 'accounting';
    case Factory = 'factory';

    /**
     * The permissions granted to this role by default (see the matrix in CLAUDE.md).
     *
     * @return list<PermissionName>
     */
    public function defaultPermissions(): array
    {
        return match ($this) {
            self::Admin => PermissionName::cases(),
            self::Sales => [
                PermissionName::PreformsView,
                PermissionName::PreformsCreate,
                PermissionName::PreformsUpdate,
                PermissionName::PreformsCancel,
                PermissionName::ProductionOrdersView,
                PermissionName::ProductionOrdersCreate,
                PermissionName::ProductionOrdersUpdate,
                PermissionName::ProductionOrdersSend,
                PermissionName::ShowroomOrdersView,
                PermissionName::ShowroomOrdersCreate,
                PermissionName::ShowroomOrdersUpdate,
                PermissionName::DeliveriesView,
                PermissionName::DeliveriesUpdate,
                PermissionName::WarehouseView,
                PermissionName::WarehouseCreate,
                PermissionName::WarehouseUpdate,
                PermissionName::MaintenanceView,
                PermissionName::MaintenanceCreate,
                PermissionName::ModelsView,
                // Prices follow models.view; the buy price needs costs.
                PermissionName::SupplierItemsView,
                PermissionName::ShowroomDisplayView,
                PermissionName::ShowroomDisplayCreate,
                PermissionName::ShowroomDisplayUpdate,
                PermissionName::CustomersView,
                PermissionName::CustomersCreate,
                PermissionName::CustomersUpdate,
                PermissionName::AreasCreate,
            ],
            self::Accounting => [
                PermissionName::PreformsView,
                PermissionName::DeliveriesView,
                PermissionName::WarehouseView,
                PermissionName::SupplierOrdersView,
                PermissionName::SupplierOrdersCreate,
                PermissionName::SupplierOrdersUpdate,
                PermissionName::SupplierItemsView,
                PermissionName::SupplierItemsCreate,
                PermissionName::SupplierItemsUpdate,
                PermissionName::CustomerAccountsView,
                PermissionName::CustomerAccountsCreate,
                PermissionName::CustomerAccountsUpdate,
                PermissionName::ModelsView,
                PermissionName::ShowroomDisplayView,
                PermissionName::CustomersView,
                PermissionName::SuppliersView,
                PermissionName::EmployeesView,
                PermissionName::EmployeesManage,
                PermissionName::CashBoxView,
                PermissionName::CashBoxManage,
            ],
            // The factory also sees the warehouse: it may need to know what is already finished.
            self::Factory => [
                PermissionName::ProductionOrdersView,
                PermissionName::WarehouseView,
                PermissionName::ModelsView,
            ],
        };
    }
}
