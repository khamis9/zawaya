import { Head, Link } from '@inertiajs/react';
import { Factory } from 'lucide-react';
import { useMemo, useState } from 'react';
import { createDataTableColumnHelper } from '@/components/data-table/features';
import { ServerDataTable } from '@/components/data-table/server-data-table';
import type { ServerTableFilter } from '@/components/data-table/server-data-table';
import { DateDisplay } from '@/components/date-display';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PrintMenu } from '@/components/print-menu';
import { ProductionOrderStatusBadge } from '@/components/production-orders/production-order-status-badge';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { productionOrders as printOrders } from '@/routes/print';
import { index, show } from '@/routes/production-orders';
import type {
    FactoryProductionOrder,
    Paginated,
    ProductionOrder,
    TableState,
} from '@/types';

type ProductionOrdersIndexProps = {
    orders: Paginated<FactoryProductionOrder>;
    table: TableState;
    factory_view: boolean;
};

const column = createDataTableColumnHelper<FactoryProductionOrder>();

export default function ProductionOrdersIndex({
    orders,
    table,
    factory_view: factoryView,
}: ProductionOrdersIndexProps) {
    const { t } = useTranslation();
    const { can } = useAuth();
    // Ids stay picked while the table is filtered or paged, in the order picked.
    const [selected, setSelected] = useState<number[]>([]);
    const pageIds = orders.data.map((order) => order.id);
    const pickedOnPage = pageIds.filter((id) => selected.includes(id));

    const toggle = (id: number, picked: boolean): void =>
        setSelected((current) =>
            picked ? [...current, id] : current.filter((value) => value !== id),
        );

    const togglePage = (picked: boolean): void =>
        setSelected((current) => [
            ...current.filter((id) => !pageIds.includes(id)),
            ...(picked ? pageIds : []),
        ]);

    const columns = useMemo(
        () =>
            column.columns([
                column.display({
                    id: 'select',
                    header: () => (
                        <Checkbox
                            checked={
                                pickedOnPage.length === 0
                                    ? false
                                    : pickedOnPage.length === pageIds.length
                                      ? true
                                      : 'indeterminate'
                            }
                            onCheckedChange={(checked) =>
                                togglePage(checked === true)
                            }
                            aria-label={t('print.select_page')}
                            className="touch-hitbox"
                        />
                    ),
                    cell: ({ row }) => (
                        <Checkbox
                            checked={selected.includes(row.original.id)}
                            onCheckedChange={(checked) =>
                                toggle(row.original.id, checked === true)
                            }
                            aria-label={t('print.select_order', {
                                name: `#${row.original.preform_number} ${row.original.model_name}`,
                            })}
                            className="touch-hitbox"
                        />
                    ),
                    meta: { className: 'w-10' },
                }),
                column.accessor('preform_number', {
                    id: 'number',
                    header: t('fields.preform_number'),
                    cell: ({ getValue }) => (
                        <span className="font-semibold tabular">
                            #{getValue()}
                        </span>
                    ),
                }),
                column.accessor('model_name', {
                    id: 'model',
                    header: t('fields.model'),
                    cell: ({ row }) => (
                        <div className="min-w-40">
                            <Link
                                href={show(row.original.id)}
                                className="touch-hitbox font-medium text-foreground underline-offset-4 outline-none hover:underline focus-visible:underline"
                            >
                                <bdi>{row.original.model_name}</bdi>
                            </Link>
                            <p className="truncate text-xs text-muted-foreground lg:hidden">
                                <bdi>{row.original.customer_name}</bdi>
                            </p>
                            <p className="text-xs font-medium sm:hidden">
                                <DateDisplay
                                    value={row.original.delivery_date}
                                />
                            </p>
                            <div className="mt-1 flex flex-wrap gap-1.5">
                                <span className="sm:hidden">
                                    <ProductionOrderStatusBadge
                                        status={row.original.status}
                                    />
                                </span>
                                {(row.original as Partial<ProductionOrder>)
                                    .review && (
                                    <StatusBadge variant="warning">
                                        {t('production_orders.review.badge')}
                                    </StatusBadge>
                                )}
                                {row.original.updated_after_sending_at && (
                                    <StatusBadge variant="warning">
                                        {t(
                                            'production_orders.updated_after_sending',
                                        )}
                                    </StatusBadge>
                                )}
                            </div>
                        </div>
                    ),
                }),
                column.accessor('customer_name', {
                    id: 'customer',
                    header: t('fields.customer'),
                    cell: ({ getValue }) => <bdi>{getValue()}</bdi>,
                    meta: { hideBelow: 'lg' },
                }),
                column.accessor('type', {
                    header: t('fields.type'),
                    enableSorting: false,
                    cell: ({ getValue }) =>
                        t(`production_orders.types.${getValue()}`),
                    meta: { hideBelow: 'lg' },
                }),
                column.accessor('delivery_date', {
                    header: t('fields.delivery_date'),
                    cell: ({ getValue }) => <DateDisplay value={getValue()} />,
                    meta: { hideBelow: 'sm' },
                }),
                column.accessor('status', {
                    header: t('fields.status'),
                    enableSorting: false,
                    cell: ({ getValue }) => (
                        <ProductionOrderStatusBadge status={getValue()} />
                    ),
                    meta: { hideBelow: 'sm' },
                }),
            ]),
        [t, selected, pageIds, pickedOnPage],
    );

    const filters: ServerTableFilter[] = [
        {
            key: 'type',
            label: t('fields.type'),
            allLabel: t('production_orders.all_types'),
            options: (['living_room', 'bedroom', 'generic'] as const).map(
                (type) => ({
                    value: type,
                    label: t(`production_orders.types.${type}`),
                }),
            ),
        },
        ...(factoryView
            ? []
            : [
                  {
                      key: 'status',
                      label: t('fields.status'),
                      allLabel: t('production_orders.all_statuses'),
                      options: [
                          ...(['draft', 'sent', 'cancelled'] as const).map(
                              (status) => ({
                                  value: status as string,
                                  label: t(
                                      `production_orders.statuses.${status}`,
                                  ),
                              }),
                          ),
                          ...(can('production_orders.delete')
                              ? [
                                    {
                                        value: 'deleted',
                                        label: t('status.archived'),
                                    },
                                ]
                              : []),
                      ],
                  },
              ]),
    ];

    return (
        <>
            <Head title={t('modules.production_orders.title')} />

            <PageContainer className="max-w-7xl">
                <PageHeader
                    title={t('modules.production_orders.title')}
                    description={
                        factoryView
                            ? t('production_orders.factory_description')
                            : t('modules.production_orders.description')
                    }
                />

                <ServerDataTable
                    columns={columns}
                    rows={orders}
                    state={table}
                    url={index.url()}
                    only={['orders', 'table']}
                    label={t('modules.production_orders.title')}
                    searchPlaceholder={t(
                        'production_orders.search_placeholder',
                    )}
                    filters={filters}
                    toolbar={
                        selected.length > 0 && (
                            <>
                                <span className="text-sm font-medium tabular">
                                    {t('print.selected_count', {
                                        count: selected.length,
                                    })}
                                </span>
                                <Button
                                    variant="ghost"
                                    onClick={() => setSelected([])}
                                >
                                    {t('print.clear_selection')}
                                </Button>
                                <PrintMenu
                                    photos
                                    actions={[
                                        {
                                            label: t('print.selected_orders'),
                                            url: (query) =>
                                                printOrders.url({
                                                    query: {
                                                        ...query,
                                                        ids: selected,
                                                    },
                                                }),
                                        },
                                    ]}
                                />
                            </>
                        )
                    }
                    dateRanges={[
                        {
                            from: 'delivery_from',
                            to: 'delivery_to',
                            label: t('fields.delivery_date'),
                        },
                    ]}
                    rowHref={(order) => show.url(order.id)}
                    getRowId={(order) => String(order.id)}
                    emptyIcon={Factory}
                    emptyTitle={t('production_orders.empty_title')}
                    emptyDescription={
                        factoryView
                            ? t('production_orders.factory_empty')
                            : t('production_orders.empty_description')
                    }
                />
            </PageContainer>
        </>
    );
}
