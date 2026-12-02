import { Head, Link } from '@inertiajs/react';
import { MoreHorizontal, PackageCheck } from 'lucide-react';
import { useMemo, useState } from 'react';
import { createDataTableColumnHelper } from '@/components/data-table/features';
import { ServerDataTable } from '@/components/data-table/server-data-table';
import type { ServerTableFilter } from '@/components/data-table/server-data-table';
import { DateDisplay } from '@/components/date-display';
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
import { WarehouseStateBadge } from '@/components/warehouse/warehouse-badges';
import {
    actionLabelKey,
    ActionIcon,
    nextActions,
    undoLabelKey,
    undoWarehouseState,
    WarehouseStateDialog,
} from '@/components/warehouse/warehouse-state-actions';
import type {
    WarehouseAction,
    WarehouseTarget,
} from '@/components/warehouse/warehouse-state-actions';
import { WarehouseTabs } from '@/components/warehouse/warehouse-tabs';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { warehouseOrders as printOrders } from '@/routes/print';
import { show } from '@/routes/preforms';
import { show as productionOrderShow } from '@/routes/production-orders';
import { show as supplierOrderShow } from '@/routes/supplier-orders';
import { index } from '@/routes/warehouse';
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

function targetOf(order: WarehouseOrder): WarehouseTarget {
    return {
        kind: order.kind,
        id: order.order_id,
        state: order.state,
        arrived_on: order.arrived_on,
    };
}

/** Where the goods are, with "ready for delivery" when the whole preform is in. */
function StateBadges({ order }: { order: WarehouseOrder }) {
    const { t } = useTranslation();

    return (
        <div className="flex flex-wrap items-center gap-1">
            {order.state === 'waiting' && order.overdue ? (
                <StatusBadge variant="danger">
                    {t('warehouse.late')}
                </StatusBadge>
            ) : (
                <WarehouseStateBadge state={order.state} />
            )}
            {order.ready && (
                <StatusBadge variant="success">
                    {t('warehouse.progress.ready')}
                </StatusBadge>
            )}
        </div>
    );
}

/**
 * What can happen to this order next (arrived, delivered, delivered directly)
 * and Undo for the last step.
 */
function OrderActions({
    order,
    onAction,
}: {
    order: WarehouseOrder;
    onAction: (order: WarehouseOrder, action: WarehouseAction) => void;
}) {
    const { t } = useTranslation();
    const undoKey = undoLabelKey(order.state);

    if (!order.can_change) {
        return null;
    }

    return (
        <DropdownMenu modal={false}>
            <DropdownMenuTrigger asChild>
                <Button variant="ghost" size="icon-sm">
                    <MoreHorizontal aria-hidden="true" />
                    <span className="sr-only">
                        {t('common.actions_for', {
                            name: `#${order.preform_number}`,
                        })}
                    </span>
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="min-w-52">
                {nextActions(order.state).map((action) => (
                    <DropdownMenuItem
                        key={action}
                        onSelect={() => onAction(order, action)}
                    >
                        <ActionIcon action={action} />
                        {t(actionLabelKey(action))}
                    </DropdownMenuItem>
                ))}
                {undoKey !== null && (
                    <DropdownMenuItem
                        onSelect={() => undoWarehouseState(targetOf(order))}
                    >
                        <UndoIcon aria-hidden="true" />
                        {t(undoKey as 'warehouse.actions.undo_arrived')}
                    </DropdownMenuItem>
                )}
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
    const [acting, setActing] = useState<{
        order: WarehouseOrder;
        action: WarehouseAction;
    } | null>(null);
    const onAction = (order: WarehouseOrder, action: WarehouseAction) =>
        setActing({ order, action });

    // Form 07's columns: name, order, where the goods are, arrival date,
    // delivery date, notes. Below `lg` the state, the delivery date and the
    // actions move into the name cell, so what matters stays in view.
    const columns = useMemo(
        () =>
            column.columns([
                column.accessor('customer_name', {
                    id: 'customer',
                    header: t('fields.name'),
                    cell: ({ row }) => (
                        <div className="min-w-36 space-y-1">
                            <div>
                                <span className="font-medium">
                                    <bdi>{row.original.customer_name}</bdi>
                                </span>
                                <p className="text-xs text-muted-foreground tabular">
                                    {row.original.preform_id !== null ? (
                                        <Link
                                            href={show(row.original.preform_id)}
                                            className="touch-hitbox text-caramel-ink underline-offset-4 outline-none hover:underline focus-visible:underline"
                                        >
                                            #{row.original.preform_number}
                                        </Link>
                                    ) : (
                                        <>#{row.original.preform_number}</>
                                    )}
                                </p>
                            </div>
                            <div className="flex flex-col items-start gap-1.5 lg:hidden">
                                <StateBadges order={row.original} />
                                <DateDisplay
                                    value={row.original.delivery_date}
                                    className={cn(
                                        'text-xs text-muted-foreground',
                                        row.original.overdue &&
                                            row.original.state === 'waiting' &&
                                            'text-danger',
                                    )}
                                />
                                <OrderActions
                                    order={row.original}
                                    onAction={onAction}
                                />
                            </div>
                        </div>
                    ),
                }),
                column.accessor('label', {
                    id: 'order',
                    header: t('warehouse.columns.order'),
                    enableSorting: false,
                    cell: ({ row }) => {
                        const order = row.original;
                        const label = (
                            <bdi className="font-medium">{order.label}</bdi>
                        );

                        return (
                            <div className="min-w-44 space-y-0.5 text-sm">
                                <p className="flex flex-wrap items-baseline gap-x-2">
                                    {order.can_open_order ? (
                                        <Link
                                            href={
                                                order.kind === 'production'
                                                    ? productionOrderShow(
                                                          order.order_id,
                                                      )
                                                    : supplierOrderShow(
                                                          order.order_id,
                                                      )
                                            }
                                            className="touch-hitbox text-foreground underline-offset-4 outline-none hover:underline focus-visible:underline"
                                        >
                                            {label}
                                        </Link>
                                    ) : (
                                        label
                                    )}
                                    <span className="text-xs text-muted-foreground">
                                        {t(`warehouse.kind.${order.kind}`)}
                                    </span>
                                </p>
                                {order.items.map((item) => (
                                    <p
                                        key={item}
                                        className="text-muted-foreground"
                                    >
                                        <bdi>{item}</bdi>
                                    </p>
                                ))}
                            </div>
                        );
                    },
                }),
                column.accessor('state', {
                    id: 'state',
                    header: t('warehouse.columns.in_warehouse'),
                    enableSorting: false,
                    cell: ({ row }) => <StateBadges order={row.original} />,
                    meta: { hideBelow: 'lg' },
                }),
                column.accessor((order) => order.arrived_on ?? '', {
                    id: 'arrived_on',
                    header: t('warehouse.columns.arrived'),
                    cell: ({ row }) =>
                        row.original.arrived_on && (
                            <DateDisplay value={row.original.arrived_on} />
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
                ...(can('warehouse.update') || can('supplier_orders.update')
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
                                      onAction={onAction}
                                  />
                              ),
                              meta: { align: 'end', hideBelow: 'lg' },
                          }),
                      ]
                    : []),
            ]),
        [t, can],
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
                { value: 'ready', label: t('warehouse.stages.ready') },
                { value: 'delivered', label: t('warehouse.stages.delivered') },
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
            key: 'ready',
            label: t('warehouse.summary.ready'),
            value: summary.ready,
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
                    getRowId={(order) => order.key}
                    emptyIcon={PackageCheck}
                    emptyTitle={t('warehouse.empty_title')}
                    emptyDescription={t('warehouse.empty_description')}
                />
            </PageContainer>

            <WarehouseStateDialog
                target={acting === null ? null : targetOf(acting.order)}
                action={acting?.action ?? 'arrive'}
                onClose={() => setActing(null)}
            />
        </>
    );
}
