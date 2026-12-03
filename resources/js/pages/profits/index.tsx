import { Head, Link } from '@inertiajs/react';
import { TrendingUp } from 'lucide-react';
import type { ReactNode } from 'react';
import { useMemo } from 'react';
import { createDataTableColumnHelper } from '@/components/data-table/features';
import { ServerDataTable } from '@/components/data-table/server-data-table';
import type { ServerTableFilter } from '@/components/data-table/server-data-table';
import { DateDisplay } from '@/components/date-display';
import { Money } from '@/components/money';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PrintMenu } from '@/components/print-menu';
import { Percent, ProfitAmount } from '@/components/profits/profit-figures';
import { StatusBadge } from '@/components/status-badge';
import { useTranslation } from '@/hooks/use-translation';
import { profits as printProfits } from '@/routes/print';
import { index, show } from '@/routes/profits';
import type { Paginated, ProfitRow, TableState } from '@/types';

type ProfitsIndexProps = {
    profits: Paginated<ProfitRow>;
    table: TableState;
    summary: {
        count: number;
        missing: number;
        sales: string;
        cost: string;
        profit: string;
        percent: number | null;
    };
    sellers: { id: number; name: string }[];
};

const column = createDataTableColumnHelper<ProfitRow>();

export default function ProfitsIndex({
    profits,
    table,
    summary,
    sellers,
}: ProfitsIndexProps) {
    const { t } = useTranslation();

    const columns = useMemo(
        () =>
            column.columns([
                column.accessor('number', {
                    header: t('fields.preform_number'),
                    cell: ({ row }) => (
                        <div className="space-y-1">
                            <Link
                                href={show(row.original.id)}
                                className="touch-hitbox font-medium text-foreground tabular underline-offset-4 outline-none hover:underline focus-visible:underline"
                            >
                                #{row.original.number}
                            </Link>
                            {row.original.missing_cost && (
                                <div>
                                    <StatusBadge variant="warning">
                                        {t('profits.missing_cost')}
                                    </StatusBadge>
                                </div>
                            )}
                        </div>
                    ),
                }),
                column.accessor((row) => row.customer.name, {
                    id: 'customer',
                    header: t('fields.customer'),
                    enableSorting: false,
                    cell: ({ getValue }) => <bdi>{getValue()}</bdi>,
                }),
                column.accessor('profit', {
                    header: t('profits.profit'),
                    cell: ({ getValue }) => (
                        <ProfitAmount
                            amount={getValue()}
                            className="font-semibold"
                        />
                    ),
                    meta: { align: 'end' },
                }),
                column.accessor('percent', {
                    header: t('profits.percent'),
                    cell: ({ getValue }) => <Percent value={getValue()} />,
                    meta: { align: 'end' },
                }),
                column.accessor('total', {
                    header: t('profits.sales'),
                    cell: ({ getValue }) => <Money amount={getValue()} />,
                    meta: { align: 'end', hideBelow: 'sm' },
                }),
                column.accessor('cost', {
                    header: t('profits.cost'),
                    cell: ({ getValue }) => <Money amount={getValue()} />,
                    meta: { align: 'end', hideBelow: 'sm' },
                }),
                column.accessor('order_date', {
                    header: t('fields.order_date'),
                    cell: ({ getValue }) => (
                        <DateDisplay
                            value={getValue()}
                            className="text-muted-foreground"
                        />
                    ),
                    meta: { hideBelow: 'md' },
                }),
                column.accessor('status', {
                    header: t('fields.status'),
                    enableSorting: false,
                    cell: ({ row }) => (
                        <StatusBadge
                            status={
                                row.original.status as
                                    | 'active'
                                    | 'pending'
                                    | 'archived'
                            }
                        />
                    ),
                    meta: { hideBelow: 'md' },
                }),
                column.accessor((row) => row.seller ?? '', {
                    id: 'seller',
                    header: t('fields.seller'),
                    enableSorting: false,
                    cell: ({ getValue }) => <bdi>{getValue()}</bdi>,
                    meta: { hideBelow: 'lg' },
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
            key: 'status',
            label: t('fields.status'),
            allLabel: t('profits.all_statuses'),
            options: [
                { value: 'active', label: t('status.active') },
                { value: 'pending', label: t('status.pending') },
                { value: 'archived', label: t('status.archived') },
            ],
        },
        {
            key: 'seller',
            label: t('fields.seller'),
            allLabel: t('preforms.all_sellers'),
            options: sellers.map((seller) => ({
                value: String(seller.id),
                label: seller.name,
            })),
        },
        {
            key: 'missing',
            label: t('profits.missing_filter'),
            allLabel: t('profits.any_cost'),
            options: [
                { value: 'only', label: t('profits.only_missing') },
                { value: 'complete', label: t('profits.only_complete') },
            ],
        },
    ];

    const figures: { key: string; label: string; value: ReactNode }[] = [
        {
            key: 'sales',
            label: t('profits.sales'),
            value: <Money amount={summary.sales} />,
        },
        {
            key: 'cost',
            label: t('profits.cost'),
            value: <Money amount={summary.cost} />,
        },
        {
            key: 'profit',
            label: t('profits.profit'),
            value: <ProfitAmount amount={summary.profit} />,
        },
        {
            key: 'percent',
            label: t('profits.average'),
            value: <Percent value={summary.percent} />,
        },
    ];

    return (
        <>
            <Head title={t('modules.profits.title')} />

            <PageContainer>
                <PageHeader
                    title={t('modules.profits.title')}
                    description={t('modules.profits.description')}
                    actions={
                        <PrintMenu
                            actions={[
                                {
                                    label: t('profits.print_list'),
                                    url: (query) =>
                                        printProfits.url({
                                            query: { ...printQuery, ...query },
                                        }),
                                },
                            ]}
                        />
                    }
                />

                <div className="space-y-2">
                    <dl className="grid grid-cols-2 gap-px overflow-hidden rounded-xl border bg-border shadow-soft lg:grid-cols-4">
                        {figures.map((figure) => (
                            <div
                                key={figure.key}
                                className="flex flex-col gap-1 bg-card p-4 sm:p-5"
                            >
                                <dt className="text-sm text-muted-foreground">
                                    {figure.label}
                                </dt>
                                <dd className="font-heading text-lg leading-tight font-semibold text-caramel-ink sm:text-2xl">
                                    {figure.value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    {summary.missing > 0 && (
                        <p className="text-sm text-warning">
                            {t('profits.missing_hint', {
                                count: summary.missing,
                            })}
                        </p>
                    )}
                </div>

                <ServerDataTable
                    columns={columns}
                    rows={profits}
                    state={table}
                    url={index.url()}
                    only={['profits', 'table', 'summary']}
                    label={t('modules.profits.title')}
                    searchPlaceholder={t('preforms.search_placeholder')}
                    filters={filters}
                    dateRanges={[
                        {
                            from: 'from',
                            to: 'to',
                            label: t('fields.order_date'),
                        },
                    ]}
                    rowHref={(row) => show.url(row.id)}
                    getRowId={(row) => String(row.id)}
                    emptyIcon={TrendingUp}
                    emptyTitle={t('profits.empty_title')}
                    emptyDescription={t('profits.empty_description')}
                />
            </PageContainer>
        </>
    );
}
