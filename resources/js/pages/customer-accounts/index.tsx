import { Head, Link } from '@inertiajs/react';
import { BookUser } from 'lucide-react';
import { useMemo } from 'react';
import { CustomerTypeBadge } from '@/components/customers/customer-type-badge';
import { createDataTableColumnHelper } from '@/components/data-table/features';
import { ServerDataTable } from '@/components/data-table/server-data-table';
import type { ServerTableFilter } from '@/components/data-table/server-data-table';
import { DateDisplay } from '@/components/date-display';
import { Money } from '@/components/money';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PrintMenu } from '@/components/print-menu';
import { PhoneLink } from '@/components/phone-link';
import { StatusBadge } from '@/components/status-badge';
import { useTranslation } from '@/hooks/use-translation';
import { todayIsoDate } from '@/lib/format';
import { toCents } from '@/lib/preforms';
import { index, show } from '@/routes/customer-accounts';
import { customerAccounts as printAccounts } from '@/routes/print';
import type { Area, CustomerAccountRow, Paginated, TableState } from '@/types';

type CustomerAccountsIndexProps = {
    accounts: Paginated<CustomerAccountRow>;
    table: TableState;
    summary: {
        outstanding: string;
        collected_month: string;
        collected_today: string;
    };
    areas: Area[];
};

const column = createDataTableColumnHelper<CustomerAccountRow>();

export default function CustomerAccountsIndex({
    accounts,
    table,
    summary,
    areas,
}: CustomerAccountsIndexProps) {
    const { t } = useTranslation();

    const columns = useMemo(
        () =>
            column.columns([
                column.accessor('name', {
                    id: 'customer',
                    header: t('fields.customer'),
                    cell: ({ row }) => (
                        <div className="min-w-40">
                            <Link
                                href={show(row.original.id)}
                                className="touch-hitbox font-medium text-foreground underline-offset-4 outline-none hover:underline focus-visible:underline"
                            >
                                <bdi>{row.original.name}</bdi>
                            </Link>
                            <div className="mt-1 flex flex-wrap gap-1.5">
                                <CustomerTypeBadge
                                    type={row.original.type}
                                    className="sm:hidden"
                                />
                                {toCents(row.original.held) > 0 && (
                                    <StatusBadge variant="warning">
                                        {t('customer_accounts.held_badge')}
                                    </StatusBadge>
                                )}
                                {row.original.archived && (
                                    <StatusBadge variant="neutral">
                                        {t('status.archived')}
                                    </StatusBadge>
                                )}
                            </div>
                        </div>
                    ),
                }),
                // What is owed comes first after the name: it is what the list is for.
                column.accessor('remaining', {
                    header: t('fields.remaining'),
                    cell: ({ getValue }) => (
                        <Money amount={getValue()} className="font-semibold" />
                    ),
                    meta: { align: 'end' },
                }),
                column.display({
                    id: 'phone',
                    header: t('fields.phone'),
                    cell: ({ row }) =>
                        row.original.phone && (
                            <PhoneLink phone={row.original.phone} />
                        ),
                    meta: { hideBelow: 'lg' },
                }),
                column.accessor((account) => account.area ?? '', {
                    id: 'area',
                    header: t('fields.area'),
                    enableSorting: false,
                    meta: { hideBelow: 'lg' },
                }),
                column.accessor('ordered', {
                    header: t('customer_accounts.ordered'),
                    cell: ({ getValue }) => <Money amount={getValue()} />,
                    meta: { align: 'end', hideBelow: 'sm' },
                }),
                column.accessor('paid', {
                    header: t('fields.paid'),
                    cell: ({ getValue }) => <Money amount={getValue()} />,
                    meta: { align: 'end', hideBelow: 'md' },
                }),
                column.accessor('last_payment_on', {
                    id: 'last_payment',
                    header: t('customer_accounts.last_payment'),
                    cell: ({ getValue }) => {
                        const value = getValue();

                        return value ? (
                            <DateDisplay
                                value={value}
                                className="text-muted-foreground"
                            />
                        ) : (
                            <span className="text-muted-foreground">
                                {t('customer_accounts.never')}
                            </span>
                        );
                    },
                    meta: { hideBelow: 'md' },
                }),
                column.accessor('next_payment_on', {
                    id: 'next_payment',
                    header: t('customer_accounts.next_payment'),
                    cell: ({ getValue, row }) => {
                        const value = getValue();

                        // Only preforms that still owe count, so a past date is overdue.
                        return (
                            value && (
                                <DateDisplay
                                    value={value}
                                    className={
                                        value < todayIsoDate() &&
                                        toCents(row.original.remaining) > 0
                                            ? 'font-medium text-danger'
                                            : 'text-muted-foreground'
                                    }
                                />
                            )
                        );
                    },
                    meta: { hideBelow: 'md' },
                }),
            ]),
        [t],
    );

    // The print shows exactly what the filters on screen select.
    const filtered = Array.isArray(table.filters) ? {} : table.filters;
    const printQuery = {
        ...(table.search ? { search: table.search } : {}),
        ...(table.sort ? { sort: table.sort, direction: table.direction } : {}),
        filter: filtered,
    };

    const filters: ServerTableFilter[] = [
        {
            key: 'balance',
            label: t('customer_accounts.balance_filter'),
            options: [
                { value: 'owing', label: t('customer_accounts.owing') },
                { value: 'all', label: t('customer_accounts.all_accounts') },
            ],
        },
        {
            key: 'quiet',
            label: t('customer_accounts.quiet_filter'),
            allLabel: t('customer_accounts.any_time'),
            options: ['30', '60', '90'].map((days) => ({
                value: days,
                label: t('customer_accounts.no_payment_in', { days }),
            })),
        },
        {
            key: 'next_payment',
            label: t('customer_accounts.next_payment'),
            allLabel: t('customer_accounts.any_time'),
            options: [
                {
                    value: 'overdue',
                    label: t('customer_accounts.payment_overdue'),
                },
            ],
        },
        {
            key: 'type',
            label: t('fields.customer_type'),
            allLabel: t('customers.all_types'),
            options: [
                { value: 'retail', label: t('customers.types.retail') },
                { value: 'wholesale', label: t('customers.types.wholesale') },
            ],
        },
        {
            key: 'area',
            label: t('fields.area'),
            allLabel: t('customers.all_areas'),
            options: areas.map((area) => ({
                value: String(area.id),
                label: area.name,
            })),
        },
    ];

    const figures = [
        {
            key: 'outstanding',
            label: t('customer_accounts.summary.outstanding'),
            hint: t('customer_accounts.summary.outstanding_hint'),
            amount: summary.outstanding,
        },
        {
            key: 'collected_month',
            label: t('customer_accounts.summary.collected_month'),
            hint: t('customer_accounts.summary.collected_hint'),
            amount: summary.collected_month,
        },
        {
            key: 'collected_today',
            label: t('customer_accounts.summary.collected_today'),
            hint: t('customer_accounts.summary.collected_hint'),
            amount: summary.collected_today,
        },
    ];

    return (
        <>
            <Head title={t('modules.customer_accounts.title')} />

            <PageContainer>
                <PageHeader
                    title={t('modules.customer_accounts.title')}
                    description={t('modules.customer_accounts.description')}
                    actions={
                        <PrintMenu
                            actions={[
                                {
                                    label: t('customer_accounts.print_list'),
                                    url: (query) =>
                                        printAccounts.url({
                                            query: { ...printQuery, ...query },
                                        }),
                                },
                            ]}
                        />
                    }
                />

                <dl className="grid grid-cols-1 gap-px overflow-hidden rounded-xl border bg-border shadow-soft sm:grid-cols-3">
                    {figures.map((figure) => (
                        <div
                            key={figure.key}
                            className="@container flex flex-col gap-1 bg-card p-4 sm:p-5"
                        >
                            <dt className="text-sm text-muted-foreground">
                                {figure.label}
                            </dt>
                            <dd>
                                <Money
                                    amount={figure.amount}
                                    className="block font-heading text-lg leading-tight font-semibold text-caramel-ink @[8rem]:text-xl @[10rem]:text-2xl"
                                />
                                <span className="mt-1 block text-xs text-muted-foreground">
                                    {figure.hint}
                                </span>
                            </dd>
                        </div>
                    ))}
                </dl>

                <ServerDataTable
                    columns={columns}
                    rows={accounts}
                    state={table}
                    url={index.url()}
                    only={['accounts', 'table', 'summary']}
                    label={t('modules.customer_accounts.title')}
                    searchPlaceholder={t('customers.search_placeholder')}
                    filters={filters}
                    rowHref={(account) => show.url(account.id)}
                    getRowId={(account) => String(account.id)}
                    emptyIcon={BookUser}
                    emptyTitle={t('customer_accounts.empty_title')}
                    emptyDescription={t('customer_accounts.empty_description')}
                />
            </PageContainer>
        </>
    );
}
