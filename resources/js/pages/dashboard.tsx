import { Head, Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    ChevronRight,
    HandCoins,
    Handshake,
    Hourglass,
    PackageSearch,
    ReceiptText,
    Truck,
    Wallet,
    Wrench,
} from 'lucide-react';
import { formatMoney } from '@/lib/format';
import { BrandLogo } from '@/components/brand-logo';
import { StatusBadge } from '@/components/status-badge';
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
        key: 'open_maintenance',
        label: 'dashboard.stats.open_maintenance',
        hint: 'dashboard.stats.open_maintenance_hint',
        icon: Wrench,
        permission: 'maintenance.view',
    },
];

export default function Dashboard({
    stats: figures,
}: {
    stats: Partial<Record<string, number | string>>;
}) {
    const { t } = useTranslation();
    const { can, roles } = useAuth();
    const user = useAuthenticatedUser();

    const firstName = user.name.trim().split(/\s+/u)[0] ?? user.name;
    const visibleStats = stats.filter((stat) => can(stat.permission));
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

                {visibleStats.length > 0 && (
                    <section
                        aria-labelledby="dashboard-overview"
                        className="space-y-4"
                    >
                        <div className="flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between sm:gap-4">
                            <h2
                                id="dashboard-overview"
                                className="text-base font-semibold"
                            >
                                {t('dashboard.overview')}
                            </h2>
                            <p className="text-xs text-muted-foreground">
                                {t('dashboard.stats_coming')}
                            </p>
                        </div>
                        <dl className="grid grid-cols-1 gap-px overflow-hidden rounded-2xl border bg-border shadow-soft sm:grid-cols-2 xl:grid-cols-4">
                            {visibleStats.map(
                                ({ key, label, hint, icon: Icon, format }) => (
                                    <div
                                        key={key}
                                        className="flex flex-col gap-4 bg-card p-5 sm:p-6"
                                    >
                                        <div className="flex items-center justify-between gap-3">
                                            <dt className="text-sm font-medium text-muted-foreground">
                                                {t(label)}
                                            </dt>
                                            <Icon
                                                aria-hidden="true"
                                                className="size-[1.125rem] text-caramel-ink"
                                                strokeWidth={1.75}
                                            />
                                        </div>
                                        <dd className="space-y-1">
                                            <span
                                                dir={
                                                    format === 'money'
                                                        ? 'ltr'
                                                        : undefined
                                                }
                                                className="block font-heading text-4xl leading-none font-semibold text-caramel-ink tabular"
                                            >
                                                {figures[key] === undefined
                                                    ? '—'
                                                    : format === 'money'
                                                      ? formatMoney(
                                                            figures[key],
                                                        )
                                                      : figures[key]}
                                            </span>
                                            <span className="block text-xs text-muted-foreground">
                                                {t(hint)}
                                            </span>
                                        </dd>
                                    </div>
                                ),
                            )}
                        </dl>
                    </section>
                )}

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
                                            {!module.available && (
                                                <span className="mt-0.5 block">
                                                    <StatusBadge
                                                        variant="neutral"
                                                        className="px-2 py-0 text-[0.6875rem]"
                                                    >
                                                        {t(
                                                            'modules.coming_soon',
                                                        )}
                                                    </StatusBadge>
                                                </span>
                                            )}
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
