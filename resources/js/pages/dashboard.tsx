import { Head, Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    ChevronRight,
    ClipboardList,
    HandCoins,
    Handshake,
    Hourglass,
    PackageSearch,
    ReceiptText,
    Truck,
    Wallet,
    Warehouse,
    Wrench,
} from 'lucide-react';
import { formatMoney } from '@/lib/format';
import { BrandLogo } from '@/components/brand-logo';
import { DashboardSection } from '@/components/dashboard/dashboard-section';
import { StatCard } from '@/components/dashboard/stat-card';
import { Badge } from '@/components/ui/badge';
import { useAuth, useAuthenticatedUser } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import type { TranslationKey } from '@/lib/i18n';
import { navGroups } from '@/lib/navigation';
import type { Permission } from '@/lib/permissions';

type DashboardStat = {
    key: string;
    label: TranslationKey;
    hint: TranslationKey;
    icon: LucideIcon;
    permission: Permission;
    /** Money figures arrive as strings ("1250.00"). */
    format?: 'money';
};

const stats: DashboardStat[] = [
    {
        key: 'open_preforms',
        label: 'dashboard.stats.open_preforms',
        hint: 'dashboard.stats.open_preforms_hint',
        icon: ReceiptText,
        permission: 'preforms.view',
    },
    {
        key: 'pending_preforms',
        label: 'dashboard.stats.pending_preforms',
        hint: 'dashboard.stats.pending_preforms_hint',
        icon: Hourglass,
        permission: 'preforms.view',
    },
    {
        key: 'deliveries_this_week',
        label: 'dashboard.stats.deliveries_this_week',
        hint: 'dashboard.stats.deliveries_this_week_hint',
        icon: Truck,
        permission: 'deliveries.view',
    },
    {
        key: 'outstanding_balance',
        label: 'dashboard.stats.outstanding_balance',
        hint: 'dashboard.stats.outstanding_balance_hint',
        icon: Wallet,
        permission: 'customer_accounts.view',
        format: 'money',
    },
    {
        key: 'collected_this_month',
        label: 'dashboard.stats.collected_this_month',
        hint: 'dashboard.stats.collected_this_month_hint',
        icon: HandCoins,
        permission: 'customer_accounts.view',
        format: 'money',
    },
    {
        key: 'owed_to_suppliers',
        label: 'dashboard.stats.owed_to_suppliers',
        hint: 'dashboard.stats.owed_to_suppliers_hint',
        icon: Handshake,
        permission: 'supplier_orders.view',
        format: 'money',
    },
    {
        key: 'supplier_orders_awaiting',
        label: 'dashboard.stats.supplier_orders_awaiting',
        hint: 'dashboard.stats.supplier_orders_awaiting_hint',
        icon: PackageSearch,
        permission: 'supplier_orders.view',
    },
    {
        key: 'orders_in_warehouse',
        label: 'dashboard.stats.orders_in_warehouse',
        hint: 'dashboard.stats.orders_in_warehouse_hint',
        icon: Warehouse,
        permission: 'warehouse.view',
    },
    {
        key: 'open_maintenance',
        label: 'dashboard.stats.open_maintenance',
        hint: 'dashboard.stats.open_maintenance_hint',
        icon: Wrench,
        permission: 'maintenance.view',
    },
];

type DashboardSectionDefinition = {
    key: string;
    title: TranslationKey;
    icon: LucideIcon;
    /** The stats of the section, in display order. */
    stats: string[];
};

/** The cards, grouped. A section with no card the user may see is not shown. */
const sections: DashboardSectionDefinition[] = [
    {
        key: 'orders',
        title: 'dashboard.sections.orders',
        icon: ReceiptText,
        stats: [
            'open_preforms',
            'pending_preforms',
            'deliveries_this_week',
            'orders_in_warehouse',
        ],
    },
    {
        key: 'money',
        title: 'dashboard.sections.money',
        icon: Wallet,
        stats: [
            'outstanding_balance',
            'collected_this_month',
            'owed_to_suppliers',
        ],
    },
    {
        key: 'operations',
        title: 'dashboard.sections.operations',
        icon: ClipboardList,
        stats: ['supplier_orders_awaiting', 'open_maintenance'],
    },
];

export default function Dashboard({
    stats: figures,
    links,
}: {
    stats: Partial<Record<string, number | string>>;
    /** Each card's list with its filter applied; absent where the viewer can't open it. */
    links: Partial<Record<string, string>>;
}) {
    const { t } = useTranslation();
    const { can, roles } = useAuth();
    const user = useAuthenticatedUser();

    const firstName = user.name.trim().split(/\s+/u)[0] ?? user.name;
    const visibleSections = sections
        .map((section) => {
            const cards = section.stats.flatMap((key) =>
                stats.filter(
                    (stat) => stat.key === key && can(stat.permission),
                ),
            );

            return {
                ...section,
                cards,
                // The title opens the page of the section's first card that has one.
                href: cards.map(({ key }) => links[key]).find(Boolean) ?? null,
            };
        })
        .filter((section) => section.cards.length > 0);
    const visibleModules = navGroups
        .flatMap((group) => group.items)
        .filter((module) => can(module.permission));

    return (
        <>
            <Head title={t('nav.dashboard')} />

            <div className="mx-auto flex w-full max-w-6xl flex-col gap-10 px-4 py-8 sm:px-6 lg:px-10 lg:py-12">
                <section className="relative overflow-hidden rounded-2xl border bg-card px-6 py-8 shadow-soft sm:px-10 sm:py-10">
                    <BrandLogo
                        variant="mark"
                        decorative
                        className="pointer-events-none absolute -end-10 -bottom-14 h-56 opacity-[0.07] sm:h-64"
                    />
                    <div className="relative max-w-xl space-y-3">
                        <div className="flex flex-wrap gap-1.5">
                            {roles.map((role) => (
                                <Badge key={role} variant="brand">
                                    {t(`roles.${role}`)}
                                </Badge>
                            ))}
                        </div>
                        <h1 className="font-heading text-[2rem] leading-tight font-semibold sm:text-[2.5rem]">
                            {t('dashboard.welcome', { name: firstName })}
                        </h1>
                        <p className="text-[0.9375rem] text-muted-foreground">
                            {t('dashboard.intro')}
                        </p>
                    </div>
                </section>

                {visibleSections.map((section) => (
                    <DashboardSection
                        key={section.key}
                        title={t(section.title)}
                        icon={section.icon}
                        href={section.href}
                    >
                        {section.cards.map(
                            ({ key, label, hint, icon, format }) => (
                                <StatCard
                                    key={key}
                                    label={t(label)}
                                    hint={t(hint)}
                                    icon={icon}
                                    isMoney={format === 'money'}
                                    href={links[key] ?? null}
                                    value={
                                        figures[key] === undefined
                                            ? null
                                            : format === 'money'
                                              ? formatMoney(figures[key])
                                              : figures[key]
                                    }
                                />
                            ),
                        )}
                    </DashboardSection>
                ))}

                {visibleModules.length > 0 && (
                    <section
                        aria-labelledby="dashboard-modules"
                        className="space-y-4"
                    >
                        <h2
                            id="dashboard-modules"
                            className="text-base font-semibold"
                        >
                            {t('dashboard.your_modules')}
                        </h2>
                        <ul className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            {visibleModules.map((module) => (
                                <li key={module.key}>
                                    <Link
                                        href={module.href()}
                                        prefetch
                                        className="group flex min-h-14 items-center gap-3 rounded-xl border border-transparent px-3 py-2.5 transition-[background-color,border-color] duration-150 hover:border-border hover:bg-card focus-visible:ring-[3px] focus-visible:ring-ring/45 focus-visible:outline-none"
                                    >
                                        <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-caramel-soft text-caramel-ink">
                                            <module.icon
                                                aria-hidden="true"
                                                className="size-[1.125rem]"
                                            />
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="line-clamp-2 block text-sm leading-snug font-medium">
                                                {t(module.title)}
                                            </span>
                                        </span>
                                        <ChevronRight
                                            aria-hidden="true"
                                            className="size-4 shrink-0 text-muted-foreground transition-transform duration-150 group-hover:translate-x-0.5 rtl:-scale-x-100 rtl:group-hover:-translate-x-0.5"
                                        />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}
