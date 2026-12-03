import { Head, Link } from '@inertiajs/react';
import { PackageSearch, Plus } from 'lucide-react';
import { useMemo, useState } from 'react';
import { createDataTableColumnHelper } from '@/components/data-table/features';
import { ServerDataTable } from '@/components/data-table/server-data-table';
import type { ServerTableFilter } from '@/components/data-table/server-data-table';
import { DateDisplay } from '@/components/date-display';
import { Money } from '@/components/money';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PrintMenu } from '@/components/print-menu';
import { SupplierOrderSheet } from '@/components/supplier-orders/supplier-order-sheet';
import { SupplierOrderStatusBadge } from '@/components/supplier-orders/supplier-order-status-badge';
import { SentBadge } from '@/components/supplier-orders/sent-badge';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { supplierOrdersLog as printLog } from '@/routes/print';
import { index, show } from '@/routes/supplier-orders';
import type { Paginated, Reference, SupplierOrder, TableState } from '@/types';

type SupplierOrdersIndexProps = {
    orders: Paginated<SupplierOrder>;
    table: TableState;
    suppliers?: Reference[];
};

const column = createDataTableColumnHelper<SupplierOrder>();

export default function SupplierOrdersIndex({
    orders,
    table,
    suppliers,
}: SupplierOrdersIndexProps) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const [creating, setCreating] = useState(false);

    // The paper form's columns: customer, order date, supplier, receipt date,
    // voucher number, details; then the total and the status.
    const columns = useMemo(
        () =>
            column.columns([
                column.accessor((order) => order.customer?.name ?? '', {
                    id: 'customer',
                    header: t('fields.customer'),
                    cell: ({ row }) => (
                        <div className="min-w-36">
                            <Link
                                href={show(row.original.id)}
                                className="touch-hitbox font-medium text-foreground underline-offset-4 outline-none hover:underline focus-visible:underline"
                            >
                                {row.original.customer ? (
                                    <bdi>{row.original.customer.name}</bdi>
                                ) : (
                                    <span className="tabular">
                                        {row.original.number}
                                    </span>
                                )}
                            </Link>
                            {row.original.customer && (
                                <p className="text-xs text-muted-foreground tabular">
                                    {row.original.number}
                                </p>
                            )}
                            {row.original.deleted_at && (
                                <StatusBadge variant="neutral" className="mt-1">
                                    {t('supplier_orders.deleted')}
                                </StatusBadge>
                            )}
                        </div>
                    ),
                }),
                column.accessor('ordered_on', {
                    header: t('fields.order_date'),
                    cell: ({ getValue }) => (
                        <DateDisplay
                            value={getValue()}
                            className="text-muted-foreground"
                        />
                    ),
                    meta: { hideBelow: 'sm' },
                }),
                column.accessor((order) => order.supplier?.name ?? '', {
                    id: 'supplier',
                    header: t('fields.supplier'),
                    cell: ({ row }) => <bdi>{row.original.supplier?.name}</bdi>,
                }),
                column.accessor((order) => order.receipt_date ?? '', {
                    id: 'receipt_date',
                    header: t('fields.receipt_date'),
                    cell: ({ row }) =>
                        row.original.receipt_date && (
                            <span className="block">
                                <DateDisplay
                                    value={row.original.receipt_date}
                                    className={
                                        row.original.received_on
                                            ? 'font-medium'
                                            : 'text-muted-foreground'
                                    }
                                />
                                {!row.original.received_on && (
                                    <span className="block text-xs text-muted-foreground">
                                        {t('supplier_orders.expected')}
                                    </span>
                                )}
                            </span>
                        ),
                    meta: { hideBelow: 'md' },
                }),
                column.accessor((order) => order.voucher_number ?? '', {
                    id: 'voucher_number',
                    header: t('fields.voucher_number'),
                    cell: ({ row }) =>
                        row.original.voucher_number && (
                            <span dir="ltr" className="tabular">
                                {row.original.voucher_number}
                            </span>
                        ),
                    meta: { hideBelow: 'lg' },
                }),
                column.accessor((order) => order.details ?? '', {
                    id: 'details',
                    header: t('fields.details'),
                    enableSorting: false,
                    cell: ({ row }) => (
                        <p className="line-clamp-2 min-w-48 text-sm">
                            <bdi>{row.original.details}</bdi>
                        </p>
                    ),
                    meta: { hideBelow: 'lg' },
                }),
                column.accessor('total', {
                    header: t('fields.total'),
                    cell: ({ getValue }) => (
                        <Money amount={getValue()} className="font-medium" />
                    ),
                }),
                column.accessor('status', {
                    header: t('fields.status'),
                    cell: ({ row }) => (
                        <span className="flex flex-wrap items-center gap-1">
                            <SupplierOrderStatusBadge
                                status={row.original.status}
                            />
                            {row.original.status !== 'cancelled' && (
                                <SentBadge sentOn={row.original.sent_at} />
                            )}
                        </span>
                    ),
                }),
            ]),
        [t],
    );

    const filters: ServerTableFilter[] = [
        {
            key: 'sent',
            label: t('supplier_orders.sending'),
            options: [
                { value: 'sent', label: t('destinations.state.sent') },
                {
                    value: 'not_sent',
                    label: t('supplier_orders.not_sent_yet'),
                },
            ],
        },
        {
            key: 'status',
            label: t('fields.status'),
            // The default ("ordered") can't be cleared, so "all" is a choice.
            options: [
                {
                    value: 'ordered',
                    label: t('supplier_orders.statuses.ordered'),
                },
                {
                    value: 'received',
                    label: t('supplier_orders.statuses.received'),
                },
                {
                    value: 'cancelled',
                    label: t('supplier_orders.statuses.cancelled'),
                },
                { value: 'all', label: t('supplier_orders.status_all') },
                ...(can('supplier_orders.delete')
                    ? [
                          {
                              value: 'deleted',
                              label: t('supplier_orders.deleted'),
                          },
                      ]
                    : []),
            ],
        },
        {
            key: 'supplier',
            label: t('fields.supplier'),
            allLabel: t('supplier_orders.all_suppliers'),
            options: (suppliers ?? []).map((supplier) => ({
                value: String(supplier.id),
                label: supplier.name,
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

    const newButton = can('supplier_orders.create') && (
        <Button onClick={() => setCreating(true)}>
            <Plus aria-hidden="true" />
            {t('supplier_orders.new')}
        </Button>
    );

    return (
        <>
            <Head title={t('modules.supplier_orders.title')} />

            <PageContainer className="max-w-7xl">
                <PageHeader
                    title={t('modules.supplier_orders.title')}
                    description={t('modules.supplier_orders.description')}
                    actions={
                        <>
                            <PrintMenu
                                amounts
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
                            {newButton}
                        </>
                    }
                />

                <ServerDataTable
                    columns={columns}
                    rows={orders}
                    state={table}
                    url={index.url()}
                    only={['orders', 'table', 'suppliers']}
                    label={t('modules.supplier_orders.title')}
                    searchPlaceholder={t('supplier_orders.search_placeholder')}
                    filters={filters}
                    dateRanges={[
                        {
                            from: 'from',
                            to: 'to',
                            label: t('fields.order_date'),
                        },
                    ]}
                    rowHref={(order) => show.url(order.id)}
                    getRowId={(order) => String(order.id)}
                    emptyIcon={PackageSearch}
                    emptyTitle={t('supplier_orders.empty_title')}
                    emptyDescription={t('supplier_orders.empty_description')}
                    emptyAction={newButton}
                />
            </PageContainer>

            {can('supplier_orders.create') && (
                <SupplierOrderSheet
                    open={creating}
                    onOpenChange={setCreating}
                />
            )}
        </>
    );
}
