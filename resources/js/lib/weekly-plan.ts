import type { LucideIcon } from 'lucide-react';
import {
    Factory,
    Truck,
    Wallet,
    Warehouse,
    Wrench,
    PackageSearch,
} from 'lucide-react';
import { addDays } from '@/lib/format';
import type { TranslationKey } from '@/lib/i18n';
import type { Permission } from '@/lib/permissions';
import { index as customerAccountsIndex } from '@/routes/customer-accounts';
import { index as deliveriesIndex } from '@/routes/deliveries';
import { index as maintenanceIndex } from '@/routes/maintenance';
import { index as productionOrdersIndex } from '@/routes/production-orders';
import { index as supplierOrdersIndex } from '@/routes/supplier-orders';
import { index as warehouseIndex } from '@/routes/warehouse';
import type { LineSummary, WarehouseProgress } from '@/types';

/**
 * The weekly plan's sections, each shown only with its permission.
 * Keep in sync with App\Enums\WeeklyPlanSection (WeeklyPlanSectionParityTest).
 */
export const WEEKLY_PLAN_SECTIONS = [
    'factory',
    'deliveries',
    'suppliers',
    'maintenance',
    'warehouse',
    'money',
] as const;

export type WeeklyPlanSection = (typeof WEEKLY_PLAN_SECTIONS)[number];

export const sectionPermissions: Record<WeeklyPlanSection, Permission> = {
    factory: 'production_orders.view',
    deliveries: 'deliveries.view',
    suppliers: 'supplier_orders.view',
    maintenance: 'maintenance.view',
    warehouse: 'warehouse.view',
    money: 'customer_accounts.view',
};

export const sectionIcons: Record<WeeklyPlanSection, LucideIcon> = {
    factory: Factory,
    deliveries: Truck,
    suppliers: PackageSearch,
    maintenance: Wrench,
    warehouse: Warehouse,
    money: Wallet,
};

/** Whether the user has at least one section, so the plan opens for them. */
export function canSeeWeeklyPlan(
    can: (permission: Permission) => boolean,
): boolean {
    return WEEKLY_PLAN_SECTIONS.some((section) =>
        can(sectionPermissions[section]),
    );
}

/**
 * The module page a section's title opens, with the filter that matches what
 * the section lists (the week's Monday keeps date-bound ones on that week).
 */
export function sectionHref(
    section: WeeklyPlanSection,
    weekStart: string,
): string {
    switch (section) {
        case 'factory':
            return productionOrdersIndex.url({
                query: {
                    filter: {
                        delivery_from: weekStart,
                        delivery_to: addDays(weekStart, 6),
                    },
                },
            });
        case 'deliveries':
            return deliveriesIndex.url({
                query: { view: 'week', date: weekStart },
            });
        case 'suppliers':
            return supplierOrdersIndex.url({
                query: { filter: { status: 'ordered' } },
            });
        case 'maintenance':
            return maintenanceIndex.url({
                query: { filter: { status: 'unfinished' } },
            });
        case 'warehouse':
            return warehouseIndex.url({
                query: { filter: { stage: 'in_warehouse' } },
            });
        case 'money':
            // Customers owing who haven't paid for 30 days: the plan's list.
            return customerAccountsIndex.url({
                query: { filter: { balance: 'owing', quiet: '30' } },
            });
    }
}

export function sectionTitle(section: WeeklyPlanSection): TranslationKey {
    return `weekly_plan.sections.${section}`;
}

export type PlanFactoryOrder = {
    id: number;
    type: 'living_room' | 'bedroom' | 'generic';
    model_name: string;
    color: string | null;
    details: string | null;
    items: {
        name: string | null;
        size: string | null;
        quantity: number;
        notes: string | null;
    }[];
    sent: boolean;
    updated_after_sending: boolean;
    /** Absent in the factory's view. */
    needs_review?: boolean;
    /** Absent in the factory's view. */
    preform_id?: number;
    preform_number: number;
    customer: string;
    area: string | null;
    delivery_date: string;
};

export type PlanDelivery = {
    preform_id: number;
    number: number;
    customer: string;
    area: string | null;
    address: string | null;
    floor: string | null;
    goods: LineSummary[];
    /** Plans made before orders had their own warehouse state have `in_warehouse` instead. */
    warehouse_progress?: WarehouseProgress;
    in_warehouse?: boolean;
    /** Only for people allowed to see money. */
    remaining?: string;
    delivery_date: string;
};

export type PlanSupplierOrder = {
    id: number;
    supplier: string;
    customer: string | null;
    preform_id: number | null;
    preform_number: number | null;
    voucher_number: string | null;
    ordered_on: string;
    expected_on: string | null;
    items: string[];
    total: string;
};

export type PlanMaintenance = {
    id: number;
    customer: string;
    phone: string | null;
    area: string | null;
    details: string;
    handled_by: string | null;
    requested_on: string;
    visit_on: string | null;
};

export type PlanWarehouseOrder = {
    /** Absent in the factory's view, which has no preform pages. */
    preform_id?: number;
    number: number;
    customer: string;
    area: string | null;
    received_on: string | null;
    delivery_date: string;
    goods: LineSummary[];
    /** Plans made before the per-order warehouse have none of these. */
    kind?: 'production' | 'supplier';
    label?: string | null;
    ready?: boolean;
};

export type PlanStaleCustomer = {
    id: number;
    name: string;
    phone: string | null;
    balance: string;
    last_payment_on: string | null;
};

export type WeeklyPlanSections = {
    factory?: {
        days: { date: string; orders: PlanFactoryOrder[] }[];
        overdue: PlanFactoryOrder[];
    };
    deliveries?: {
        days: { date: string; deliveries: PlanDelivery[] }[];
        overdue_count: number;
    };
    suppliers?: {
        expected: PlanSupplierOrder[];
        overdue: PlanSupplierOrder[];
    };
    maintenance?: {
        scheduled: PlanMaintenance[];
        unscheduled: PlanMaintenance[];
    };
    warehouse?: { orders: PlanWarehouseOrder[] };
    money?: {
        to_collect: string;
        stale_customers: PlanStaleCustomer[];
        /** Only with supplier_orders.view. */
        owed_to_suppliers?: string;
    };
};

export type WeeklyPlan = {
    week_start: string;
    week_end: string;
    generated_at: string;
    generated_by: string | null;
    sections: WeeklyPlanSections;
};
