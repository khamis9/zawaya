import { Head, Link, router } from '@inertiajs/react';
import { MoreHorizontal, PackageCheck, Pencil } from 'lucide-react';
import { useMemo, useState } from 'react';
import { createDataTableColumnHelper } from '@/components/data-table/features';
import { ServerDataTable } from '@/components/data-table/server-data-table';
import type { ServerTableFilter } from '@/components/data-table/server-data-table';
import { DateDisplay } from '@/components/date-display';
import { LineSummaryList } from '@/components/line-summary';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PrintMenu } from '@/components/print-menu';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UndoIcon } from '@/components/undo-icon';
import { ReceiveDialog } from '@/components/warehouse/receive-dialog';
import type { ReceivableOrder } from '@/components/warehouse/receive-dialog';
import { WarehouseTabs } from '@/components/warehouse/warehouse-tabs';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { warehouseOrders as printOrders } from '@/routes/print';
import { show } from '@/routes/preforms';
import { index } from '@/routes/warehouse';
import { undo } from '@/routes/warehouse/receipt';
import type {
    Area,
    Paginated,
    TableState,
    WarehouseOrder,
    WarehouseSummary,
} from '@/types';

type WarehouseIndexProps = {
    orders: Paginated<WarehouseOrder>;
    table: TableState;
    summary: WarehouseSummary;
    areas?: Area[];
};

const column = createDataTableColumnHelper<WarehouseOrder>();

/** In the warehouse, late (past its delivery date) or simply not here yet. */
function StageBadge({ order }: { order: WarehouseOrder }) {
    const { t } = useTranslation();

    if (order.in_warehouse) {
        return (
            <StatusBadge variant="success">
                {t('warehouse.in_warehouse')}
            </StatusBadge>
        );
    }

    return order.overdue ? (
        <StatusBadge variant="danger">{t('warehouse.late')}</StatusBadge>
    ) : (
        <StatusBadge variant="warning">
            {t('warehouse.not_received')}
        </StatusBadge>
    );
}

/**
 * "Received in warehouse" for an order still missing; for one that arrived, a
 * menu to change the date and note or to undo the receipt.
 */
function OrderActions({
    order,
    onReceive,
}: {
    order: WarehouseOrder;
    onReceive: (order: ReceivableOrder) => void;
}) {
    const { t } = useTranslation();
    const target: ReceivableOrder = {
        id: order.id,
        number: order.number,
        order_date: order.order_date,
        received_on: order.received_on,
        note: order.note,
    };

    if (!order.in_warehouse) {
        return (
            <Button
                size="sm"
                variant="outline"
                onClick={() => onReceive(target)}
            >
                <PackageCheck aria-hidden="true" />
                {t('warehouse.receive.action')}
            </Button>
        );
    }

    return (
        <DropdownMenu modal={false}>
            <DropdownMenuTrigger asChild>
                <Button variant="ghost" size="icon-sm">
                    <MoreHorizontal aria-hidden="true" />
                    <span className="sr-only">
                        {t('common.actions_for', { name: `#${order.number}` })}
                    </span>
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="min-w-48">
                <DropdownMenuItem onSelect={() => onReceive(target)}>
                    <Pencil aria-hidden="true" />
                    {t('warehouse.receive.change')}
                </DropdownMenuItem>
                <DropdownMenuItem
                    onSelect={() =>
                        router.delete(undo.url(order.id), {
                            preserveScroll: true,
                        })
                    }
                >
                    <UndoIcon aria-hidden="true" />
                    {t('warehouse.receive.undo')}
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

export default function WarehouseIndex({
    orders,
    table,
    summary,
    areas,
}: WarehouseIndexProps) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const [receiving, setReceiving] = useState<ReceivableOrder | null>(null);
    const canUpdate = can('warehouse.update');
    const canOpenPreform = can('preforms.view');

    // Form 07's columns: name, order, in the warehouse, receipt date, delivery
    // date, notes. Below `lg` the stage, the delivery date and the action move
    // into the name cell, so what matters stays in view on a tablet.
    const columns = useMemo(
        () =>
            column.columns([
                column.accessor('customer_name', {
                    id: 'customer',
                    header: t('fields.name'),
                    cell: ({ row }) => (
                        <div className="min-w-36 space-y-1">
                            <div>
                                {canOpenPreform ? (
                                    <Link
                                        href={show(row.original.id)}
                                        className="touch-hitbox font-medium text-foreground underline-offset-4 outline-none hover:underline focus-visible:underline"
                                    >
                                        <bdi>{row.original.customer_name}</bdi>
                                    </Link>
                                ) : (
                                    <span className="font-medium">
                                        <bdi>{row.original.customer_name}</bdi>
                                    </span>
                                )}
                                <p className="text-xs text-muted-foreground tabular">
                                    #{row.original.number}
                                </p>
                            </div>
                            <div className="flex flex-col items-start gap-1.5 lg:hidden">
                                <StageBadge order={row.original} />
                                <DateDisplay
                                    value={row.original.delivery_date}
                                    className={cn(
                                        'text-xs text-muted-foreground',
                                        row.original.overdue &&
                                            !row.original.in_warehouse &&
                                            'text-danger',
                                    )}
                                />
                                {canUpdate && (
                                    <OrderActions
                                        order={row.original}
                                        onReceive={setReceiving}
                                    />
                                )}
                            </div>
                        </div>
                    ),
                }),
                column.accessor('lines', {
                    id: 'order',
                    header: t('warehouse.columns.order'),
                    enableSorting: false,
                    cell: ({ getValue }) => (
                        <LineSummaryList
                            lines={getValue()}
                            className="min-w-44"
                        />
                    ),
                }),
                column.accessor('in_warehouse', {
                    id: 'in_warehouse',
                    header: t('warehouse.columns.in_warehouse'),
                    enableSorting: false,
                    cell: ({ row }) => <StageBadge order={row.original} />,
                    meta: { hideBelow: 'lg' },
                }),
                column.accessor((order) => order.received_on ?? '', {
                    id: 'received_on',
                    header: t('fields.received_on'),
                    cell: ({ row }) =>
                        row.original.received_on && (
                            <DateDisplay value={row.original.received_on} />
                        ),
                    meta: { hideBelow: 'lg' },
                }),
                column.accessor('delivery_date', {
                    header: t('fields.delivery_date'),
                    cell: ({ row }) => (
                        <DateDisplay
                            value={row.original.delivery_date}
                            className={cn(
                                'font-medium',
                                row.original.overdue && 'text-danger',
                            )}
                        />
                    ),
                    meta: { hideBelow: 'lg' },
                }),
                column.accessor((order) => order.note ?? '', {
                    id: 'notes',
                    header: t('fields.notes'),
                    enableSorting: false,
                    cell: ({ row }) =>
                        row.original.note && (
                            <p className="line-clamp-2 min-w-40 text-sm">
                                <bdi>{row.original.note}</bdi>
                            </p>
                        ),
                    meta: { hideBelow: 'lg' },
                }),
                ...(canUpdate
                    ? [
                          column.display({
                              id: 'actions',
                              header: () => (
                                  <span className="sr-only">
                                      {t('common.actions')}
                                  </span>
                              ),
                              cell: ({ row }) => (
                                  <OrderActions
                                      order={row.original}
                                      onReceive={setReceiving}
                                  />
                              ),
                              meta: { align: 'end', hideBelow: 'lg' },
                          }),
                      ]
                    : []),
            ]),
        [t, canUpdate, canOpenPreform],
    );

    const filters: ServerTableFilter[] = [
        {
            key: 'stage',
            label: t('warehouse.stage'),
            // The default ("in warehouse") can't be cleared, so "all" is a choice.
            options: [
                {
                    value: 'in_warehouse',
                    label: t('warehouse.stages.in_warehouse'),
                },
                { value: 'waiting', label: t('warehouse.stages.waiting') },
                { value: 'all', label: t('warehouse.stages.all') },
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

    const stats = [
        {
            key: 'in_warehouse',
            label: t('warehouse.summary.in_warehouse'),
            value: summary.in_warehouse,
        },
        {
            key: 'waiting',
            label: t('warehouse.summary.waiting'),
            value: summary.count,
        },
        {
            key: 'late',
            label: t('warehouse.summary.late'),
            value: summary.late,
            alert: summary.late > 0,
        },
    ];

    return (
        <>
            <Head title={t('modules.warehouse.title')} />

            <PageContainer className="max-w-7xl">
                <PageHeader
                    title={t('modules.warehouse.title')}
                    description={t('modules.warehouse.description')}
                    actions={
                        <PrintMenu
                            actions={[
                                {
                                    label: t('print.warehouse_orders_list'),
                                    url: (query) =>
                                        printOrders.url({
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

                <div className="flex flex-col gap-4 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
                    <WarehouseTabs current="orders" />
                    <dl className="flex flex-wrap gap-x-6 gap-y-1 text-sm">
                        {stats.map((stat) => (
                            <div
                                key={stat.key}
                                className="flex items-baseline gap-1.5"
                            >
                                <dd
                                    className={cn(
                                        'order-first text-base font-semibold tabular',
                                        stat.alert && 'text-danger',
                                    )}
                                >
                                    {stat.value}
                                </dd>
                                <dt className="text-muted-foreground">
                                    {stat.label}
                                </dt>
                            </div>
                        ))}
                    </dl>
                </div>

                <ServerDataTable
                    columns={columns}
                    rows={orders}
                    state={table}
                    url={index.url()}
                    only={['orders', 'table', 'summary', 'areas']}
                    label={t('warehouse.tabs.orders')}
                    searchPlaceholder={t('warehouse.search_placeholder')}
                    filters={filters}
                    dateRanges={[
                        {
                            from: 'delivery_from',
                            to: 'delivery_to',
                            label: t('fields.delivery_date'),
                        },
                    ]}
                    getRowId={(order) => String(order.id)}
                    emptyIcon={PackageCheck}
                    emptyTitle={t('warehouse.empty_title')}
                    emptyDescription={t('warehouse.empty_description')}
                />
            </PageContainer>

            {canUpdate && (
                <ReceiveDialog
                    order={receiving}
                    onClose={() => setReceiving(null)}
                />
            )}
        </>
    );
}
