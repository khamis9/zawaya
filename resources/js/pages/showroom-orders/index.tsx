import { Head, Link } from '@inertiajs/react';
import { ClipboardList } from 'lucide-react';
import { useMemo } from 'react';
import { createDataTableColumnHelper } from '@/components/data-table/features';
import { ServerDataTable } from '@/components/data-table/server-data-table';
import type { ServerTableFilter } from '@/components/data-table/server-data-table';
import { DateDisplay } from '@/components/date-display';
import { LineSummaryList } from '@/components/line-summary';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PhoneLink } from '@/components/phone-link';
import { PrintMenu } from '@/components/print-menu';
import { StatusBadge } from '@/components/status-badge';
import { useTranslation } from '@/hooks/use-translation';
import { formatWeekday } from '@/lib/format';
import { showroomOrdersLog as printLog } from '@/routes/print';
import { show } from '@/routes/preforms';
import { index } from '@/routes/showroom-orders';
import type { Area, Paginated, ShowroomOrder, TableState } from '@/types';

type ShowroomOrdersIndexProps = {
    orders: Paginated<ShowroomOrder>;
    table: TableState;
    /** How many orders fall on each delivery date, across all pages. */
    date_counts: Record<string, number>;
    areas?: Area[];
};

const column = createDataTableColumnHelper<ShowroomOrder>();

export default function ShowroomOrdersIndex({
    orders,
    table,
    date_counts: dateCounts,
    areas,
}: ShowroomOrdersIndexProps) {
    const { t, locale } = useTranslation();
    const grouped = table.sort === 'delivery_date';

    const columns = useMemo(
        () =>
            column.columns([
                column.accessor('customer_name', {
                    id: 'customer',
                    header: t('fields.customer'),
                    cell: ({ row }) => (
                        <div className="min-w-40">
                            <Link
                                href={show(row.original.id)}
                                className="touch-hitbox font-medium text-foreground underline-offset-4 outline-none hover:underline focus-visible:underline"
                            >
                                <bdi>{row.original.customer_name}</bdi>
                            </Link>
                            <p className="text-xs text-muted-foreground tabular">
                                #{row.original.number}
                            </p>
                            {row.original.status === 'pending' && (
                                <StatusBadge
                                    status="pending"
                                    className="mt-1"
                                />
                            )}
                        </div>
                    ),
                }),
                column.accessor((order) => order.phone?.display ?? '', {
                    id: 'phone',
                    header: t('fields.phone'),
                    enableSorting: false,
                    cell: ({ row }) =>
                        row.original.phone && (
                            <PhoneLink phone={row.original.phone} />
                        ),
                    meta: { hideBelow: 'md' },
                }),
                column.accessor('order_date', {
                    header: t('fields.order_date'),
                    cell: ({ getValue }) => (
                        <DateDisplay
                            value={getValue()}
                            className="text-muted-foreground"
                        />
                    ),
                    meta: { hideBelow: 'lg' },
                }),
                column.accessor('delivery_date', {
                    header: t('fields.delivery_date'),
                    cell: ({ getValue }) => (
                        <DateDisplay
                            value={getValue()}
                            className="font-medium"
                        />
                    ),
                    meta: { hideBelow: 'sm' },
                }),
                column.accessor('area', {
                    header: t('fields.area'),
                    enableSorting: false,
                    meta: { hideBelow: 'md' },
                }),
                column.accessor('lines', {
                    id: 'details',
                    header: t('fields.details'),
                    enableSorting: false,
                    cell: ({ row, getValue }) => (
                        <LineSummaryList
                            lines={getValue()}
                            destinations={row.original.destinations}
                            className="min-w-56"
                        />
                    ),
                }),
            ]),
        [t],
    );

    const filters: ServerTableFilter[] = [
        {
            key: 'period',
            label: t('showroom_orders.period'),
            options: [
                {
                    value: 'upcoming',
                    label: t('showroom_orders.period_upcoming'),
                },
                { value: 'all', label: t('showroom_orders.period_all') },
            ],
        },
        {
            key: 'status',
            label: t('fields.status'),
            allLabel: t('showroom_orders.all_statuses'),
            options: [
                { value: 'active', label: t('status.active') },
                { value: 'pending', label: t('status.pending') },
            ],
        },
        {
            key: 'area',
            label: t('fields.area'),
            allLabel: t('customers.all_areas'),
            options: (areas ?? []).map((area) => ({
                value: String(area.id),
                label: area.name,
            })),
        },
    ];

    // The print shows exactly what the filters on screen select.
    const filtered = Array.isArray(table.filters) ? {} : table.filters;
    const printQuery = {
        ...(table.search ? { search: table.search } : {}),
        ...(table.sort ? { sort: table.sort, direction: table.direction } : {}),
        filter: filtered,
    };

    return (
        <>
            <Head title={t('modules.showroom_orders.title')} />

            <PageContainer className="max-w-7xl">
                <PageHeader
                    title={t('modules.showroom_orders.title')}
                    description={t('showroom_orders.hint')}
                    actions={
                        <PrintMenu
                            actions={[
                                {
                                    label: t('print.orders_log'),
                                    url: (query) =>
                                        printLog.url({
                                            query: {
                                                ...printQuery,
                                                ...query,
                                            },
                                        }),
                                },
                            ]}
                        />
                    }
                />

                <ServerDataTable
                    columns={columns}
                    rows={orders}
                    state={table}
                    url={index.url()}
                    only={['orders', 'table', 'date_counts']}
                    label={t('modules.showroom_orders.title')}
                    searchPlaceholder={t('showroom_orders.search_placeholder')}
                    filters={filters}
                    dateRanges={[
                        {
                            from: 'delivery_from',
                            to: 'delivery_to',
                            label: t('fields.delivery_date'),
                        },
                    ]}
                    rowHref={(order) => show.url(order.id)}
                    getRowId={(order) => String(order.id)}
                    groupHeader={
                        grouped
                            ? (order, previous) =>
                                  previous?.delivery_date ===
                                  order.delivery_date ? null : (
                                      <span className="flex flex-wrap items-baseline gap-x-3">
                                          <span>
                                              {formatWeekday(
                                                  order.delivery_date,
                                                  locale,
                                              )}{' '}
                                              <DateDisplay
                                                  value={order.delivery_date}
                                              />
                                          </span>
                                          <span className="text-xs font-normal text-muted-foreground">
                                              {t(
                                                  'showroom_orders.group_count',
                                                  {
                                                      count:
                                                          dateCounts[
                                                              order
                                                                  .delivery_date
                                                          ] ?? 0,
                                                  },
                                              )}
                                          </span>
                                      </span>
                                  )
                            : undefined
                    }
                    emptyIcon={ClipboardList}
                    emptyTitle={t('showroom_orders.empty_title')}
                    emptyDescription={t('showroom_orders.empty_description')}
                />
            </PageContainer>
        </>
    );
}
