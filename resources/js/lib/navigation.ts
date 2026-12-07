import type { RouteDefinition } from '@/wayfinder';
import type { LucideIcon } from 'lucide-react';
import {
    Archive,
    BookUser,
    CalendarRange,
    ClipboardList,
    Factory,
    Handshake,
    LayoutDashboard,
    Boxes,
    PackageSearch,
    ReceiptText,
    Settings2,
    ShieldCheck,
    Sofa,
    Store,
    TrendingUp,
    Truck,
    Users,
    Wallet,
    Warehouse,
    Wrench,
} from 'lucide-react';
import type { TranslationKey } from '@/lib/i18n';
import type { Permission } from '@/lib/permissions';
import { dashboard } from '@/routes';
import { index as adminRolesIndex } from '@/routes/admin/roles';
import { index as adminSettingsIndex } from '@/routes/admin/settings';
import { index as adminUsersIndex } from '@/routes/admin/users';
import { index as cashBoxIndex } from '@/routes/cash-box';
import { index as customerAccountsIndex } from '@/routes/customer-accounts';
import { index as customersIndex } from '@/routes/customers';
import { index as deliveriesIndex } from '@/routes/deliveries';
import { index as maintenanceIndex } from '@/routes/maintenance';
import { index as modelsIndex } from '@/routes/models';
import { index as preformsIndex } from '@/routes/preforms';
import { index as productionOrdersIndex } from '@/routes/production-orders';
import { index as profitsIndex } from '@/routes/profits';
import { index as showroomDisplayIndex } from '@/routes/showroom-display';
import { index as showroomOrdersIndex } from '@/routes/showroom-orders';
import { index as supplierItemsIndex } from '@/routes/supplier-items';
import { index as supplierOrdersIndex } from '@/routes/supplier-orders';
import { index as employeesIndex } from '@/routes/employees';
import { index as suppliersIndex } from '@/routes/suppliers';
import { index as weeklyPlanIndex } from '@/routes/weekly-plan';
import { index as warehouseIndex } from '@/routes/warehouse';

export type ModuleKey =
    | 'preforms'
    | 'production_orders'
    | 'showroom_orders'
    | 'deliveries'
    | 'warehouse'
    | 'supplier_orders'
    | 'maintenance'
    | 'customer_accounts'
    | 'profits'
    | 'cash_box'
    | 'models'
    | 'showroom_display'
    | 'customers'
    | 'suppliers'
    | 'supplier_items'
    | 'employees'
    | 'users'
    | 'settings';

export type RoadmapPhase = 1 | 2 | 3;

export type ModuleDefinition = {
    key: ModuleKey;
    title: TranslationKey;
    description: TranslationKey;
    href: () => RouteDefinition<'get'>;
    icon: LucideIcon;
    permission: Permission;
    /** Internal roadmap phase (see CLAUDE.md). Never shown to users. */
    phase: RoadmapPhase;
    /** Whether the module is built. Unbuilt modules show a "Coming soon" badge. */
    available: boolean;
    /** Other pages that belong to this module (its nav item stays active there). */
    alsoActiveOn?: ReadonlyArray<() => RouteDefinition<'get'>>;
};

export type NavGroup = {
    key: string;
    title: TranslationKey;
    items: ModuleDefinition[];
};

export const dashboardNavItem = {
    title: 'nav.dashboard',
    href: dashboard,
    icon: LayoutDashboard,
} as const satisfies {
    title: TranslationKey;
    href: () => RouteDefinition<'get'>;
    icon: LucideIcon;
};

/**
 * The weekly plan sits under the dashboard for anyone with at least one of its
 * sections (canSeeWeeklyPlan in lib/weekly-plan.ts).
 */
export const weeklyPlanNavItem = {
    title: 'nav.weekly_plan',
    href: weeklyPlanIndex,
    icon: CalendarRange,
} as const satisfies {
    title: TranslationKey;
    href: () => RouteDefinition<'get'>;
    icon: LucideIcon;
};

/** Whether the page is the preforms list filtered to archived (delivered). */
export function isPreformArchive(url: string): boolean {
    const [path, query] = url.split('?');

    return (
        path === preformsIndex.url() &&
        new URLSearchParams(query).get('filter[status]') === 'archived'
    );
}

/**
 * A shortcut to that list, under Sales for anyone who sees preforms. Not a
 * module of its own.
 */
export const preformArchiveNavItem = {
    title: 'nav.archive',
    href: () => preformsIndex({ query: { filter: { status: 'archived' } } }),
    icon: Archive,
    permission: 'preforms.view',
    isActiveOn: isPreformArchive,
} as const;

/**
 * Every business module, in sidebar order. Pages, the dashboard and the
 * sidebar all read from here so titles, icons and permissions never drift.
 */
export const modules = {
    preforms: {
        key: 'preforms',
        title: 'modules.preforms.title',
        description: 'modules.preforms.description',
        href: preformsIndex,
        icon: ReceiptText,
        permission: 'preforms.view',
        phase: 1,
        available: true,
    },
    production_orders: {
        key: 'production_orders',
        title: 'modules.production_orders.title',
        description: 'modules.production_orders.description',
        href: productionOrdersIndex,
        icon: Factory,
        permission: 'production_orders.view',
        phase: 1,
        available: true,
    },
    showroom_orders: {
        key: 'showroom_orders',
        title: 'modules.showroom_orders.title',
        description: 'modules.showroom_orders.description',
        href: showroomOrdersIndex,
        icon: ClipboardList,
        permission: 'showroom_orders.view',
        phase: 1,
        available: true,
    },
    deliveries: {
        key: 'deliveries',
        title: 'modules.deliveries.title',
        description: 'modules.deliveries.description',
        href: deliveriesIndex,
        icon: Truck,
        permission: 'deliveries.view',
        phase: 1,
        available: true,
    },
    warehouse: {
        key: 'warehouse',
        title: 'modules.warehouse.title',
        description: 'modules.warehouse.description',
        href: warehouseIndex,
        icon: Warehouse,
        permission: 'warehouse.view',
        phase: 2,
        available: true,
    },
    supplier_orders: {
        key: 'supplier_orders',
        title: 'modules.supplier_orders.title',
        description: 'modules.supplier_orders.description',
        href: supplierOrdersIndex,
        icon: PackageSearch,
        permission: 'supplier_orders.view',
        phase: 2,
        available: true,
    },
    maintenance: {
        key: 'maintenance',
        title: 'modules.maintenance.title',
        description: 'modules.maintenance.description',
        href: maintenanceIndex,
        icon: Wrench,
        permission: 'maintenance.view',
        phase: 2,
        available: true,
    },
    customer_accounts: {
        key: 'customer_accounts',
        title: 'modules.customer_accounts.title',
        description: 'modules.customer_accounts.description',
        href: customerAccountsIndex,
        icon: BookUser,
        permission: 'customer_accounts.view',
        phase: 2,
        available: true,
    },
    profits: {
        key: 'profits',
        title: 'modules.profits.title',
        description: 'modules.profits.description',
        href: profitsIndex,
        icon: TrendingUp,
        permission: 'profits.view',
        phase: 3,
        available: true,
    },
    cash_box: {
        key: 'cash_box',
        title: 'modules.cash_box.title',
        description: 'modules.cash_box.description',
        href: cashBoxIndex,
        icon: Wallet,
        permission: 'cash_box.view',
        phase: 3,
        available: true,
    },
    models: {
        key: 'models',
        title: 'modules.models.title',
        description: 'modules.models.description',
        href: modelsIndex,
        icon: Sofa,
        permission: 'models.view',
        phase: 1,
        available: true,
    },
    showroom_display: {
        key: 'showroom_display',
        title: 'modules.showroom_display.title',
        description: 'modules.showroom_display.description',
        href: showroomDisplayIndex,
        icon: Store,
        permission: 'showroom_display.view',
        phase: 1,
        available: true,
    },
    customers: {
        key: 'customers',
        title: 'modules.customers.title',
        description: 'modules.customers.description',
        href: customersIndex,
        icon: Users,
        permission: 'customers.view',
        phase: 1,
        available: true,
    },
    suppliers: {
        key: 'suppliers',
        title: 'modules.suppliers.title',
        description: 'modules.suppliers.description',
        href: suppliersIndex,
        icon: Handshake,
        permission: 'suppliers.view',
        phase: 1,
        available: true,
    },
    supplier_items: {
        key: 'supplier_items',
        title: 'modules.supplier_items.title',
        description: 'modules.supplier_items.description',
        href: supplierItemsIndex,
        icon: Boxes,
        permission: 'supplier_items.view',
        phase: 2,
        available: true,
    },
    employees: {
        key: 'employees',
        title: 'modules.employees.title',
        description: 'modules.employees.description',
        href: employeesIndex,
        icon: Users,
        permission: 'employees.view',
        phase: 3,
        available: true,
    },
    users: {
        key: 'users',
        title: 'modules.users.title',
        description: 'modules.users.description',
        href: adminUsersIndex,
        icon: ShieldCheck,
        permission: 'users.view',
        phase: 1,
        available: true,
        alsoActiveOn: [adminRolesIndex],
    },
    settings: {
        key: 'settings',
        title: 'modules.settings.title',
        description: 'modules.settings.description',
        href: adminSettingsIndex,
        icon: Settings2,
        permission: 'settings.manage',
        phase: 1,
        available: true,
    },
} as const satisfies Record<ModuleKey, ModuleDefinition>;

export const navGroups: NavGroup[] = [
    {
        key: 'sales',
        title: 'nav.groups.sales',
        items: [modules.preforms, modules.production_orders],
    },
    {
        key: 'operations',
        title: 'nav.groups.operations',
        items: [
            modules.showroom_orders,
            modules.deliveries,
            modules.warehouse,
            modules.supplier_orders,
            modules.maintenance,
        ],
    },
    {
        key: 'finance',
        title: 'nav.groups.finance',
        items: [
            modules.customer_accounts,
            modules.cash_box,
            modules.profits,
            modules.employees,
        ],
    },
    {
        key: 'catalog',
        title: 'nav.groups.catalog',
        items: [
            modules.models,
            modules.showroom_display,
            modules.customers,
            modules.suppliers,
            modules.supplier_items,
        ],
    },
    {
        key: 'administration',
        title: 'nav.groups.administration',
        items: [modules.users, modules.settings],
    },
];
