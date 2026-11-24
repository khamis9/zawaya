<?php

namespace App\Enums;

use App\Models\User;

/**
 * The sections of the weekly plan, each shown only to users with its permission.
 *
 * Keep in sync with resources/js/lib/weekly-plan.ts (enforced by WeeklyPlanSectionParityTest).
 */
enum WeeklyPlanSection: string
{
    case Factory = 'factory';
    case Deliveries = 'deliveries';
    case Suppliers = 'suppliers';
    case Maintenance = 'maintenance';
    case Warehouse = 'warehouse';
    case Money = 'money';

    public function permission(): PermissionName
    {
        return match ($this) {
            self::Factory => PermissionName::ProductionOrdersView,
            self::Deliveries => PermissionName::DeliveriesView,
            self::Suppliers => PermissionName::SupplierOrdersView,
            self::Maintenance => PermissionName::MaintenanceView,
            self::Warehouse => PermissionName::WarehouseView,
            self::Money => PermissionName::CustomerAccountsView,
        };
    }

    /**
     * The sections this user may see, in plan order.
     *
     * @return list<self>
     */
    public static function visibleTo(User $user): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $section): bool => $user->can($section->permission()->value),
        ));
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $section): string => $section->value, self::cases());
    }
}
