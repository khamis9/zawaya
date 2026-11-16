import { Head, Link } from '@inertiajs/react';
import { Boxes, Plus } from 'lucide-react';
import { useMemo, useState } from 'react';
import { createDataTableColumnHelper } from '@/components/data-table/features';
import { ServerDataTable } from '@/components/data-table/server-data-table';
import type {
    ServerSortOption,
    ServerTableFilter,
} from '@/components/data-table/server-data-table';
import { DateDisplay } from '@/components/date-display';
import { CatalogImage } from '@/components/images/catalog-image';
import { CardGrid } from '@/components/models/model-card';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PrintMenu } from '@/components/print-menu';
import { Button } from '@/components/ui/button';
import { StockItemSheet } from '@/components/warehouse/stock-item-sheet';
import {
    StockItemCard,
    StockRowActions,
} from '@/components/warehouse/stock-item-card';
import { StockStatusBadge } from '@/components/warehouse/stock-status-badge';
import { WarehouseTabs } from '@/components/warehouse/warehouse-tabs';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { stockList as printStock } from '@/routes/print';
import { index, show } from '@/routes/warehouse/stock';
import type { Paginated, StockItem, TableState } from '@/types';

type StockIndexProps = {
    items: Paginated<StockItem>;
    table: TableState;
    units_in_stock: number;
};

const column = createDataTableColumnHelper<StockItem>();

export default function StockIndex({
    items,
    table,
    units_in_stock: unitsInStock,
}: StockIndexProps) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const [creating, setCreating] = useState(false);

    const columns = useMemo(
        () =>
            column.columns([
                column.accessor('name', {
                    header: t('fields.item_name'),
                    cell: ({ row }) => (
                        <div className="flex min-w-52 items-center gap-3">
                            <CatalogImage
                                image={row.original.image}
                                alt=""
                                className="size-11 shrink-0 rounded-md"
                            />
                            <div className="min-w-0">
                                <Link
                                    href={show(row.original.id)}
                                    className="touch-hitbox font-medium text-foreground underline-offset-4 outline-none hover:underline focus-visible:underline"
                                >
                                    <bdi>{row.original.name}</bdi>
                                </Link>
                                {row.original.contents && (
                                    <p className="truncate text-xs text-muted-foreground">
                                        <bdi>{row.original.contents}</bdi>
                                    </p>
                                )}
                            </div>
                        </div>
                    ),
                }),
                column.accessor('quantity', {
                    header: t('fields.quantity'),
                    cell: ({ getValue }) => (
                        <span className="font-medium tabular">
                            {getValue()}
                        </span>
                    ),
                }),
                column.accessor((item) => item.color ?? '', {
                    id: 'color',
                    header: t('fields.color'),
                    enableSorting: false,
                    meta: { hideBelow: 'md' },
                }),
                column.accessor((item) => item.location ?? '', {
                    id: 'location',
                    header: t('fields.location'),
                    enableSorting: false,
                    meta: { hideBelow: 'lg' },
                }),
                column.accessor('stocked_on', {
                    header: t('fields.date_in'),
                    cell: ({ getValue }) => (
                        <DateDisplay
                            value={getValue()}
                            className="text-muted-foreground"
                        />
                    ),
                    meta: { hideBelow: 'lg' },
                }),
                column.accessor('status', {
                    header: t('fields.status'),
                    cell: ({ row }) => (
                        <StockStatusBadge
                            status={row.original.status}
                            archived={row.original.deleted_at !== null}
                        />
                    ),
                    meta: { hideBelow: 'sm' },
                }),
                column.display({
                    id: 'actions',
                    header: () => (
                        <span className="sr-only">{t('common.actions')}</span>
                    ),
                    cell: ({ row }) => <StockRowActions item={row.original} />,
                    meta: { align: 'end', className: 'w-14' },
                }),
            ]),
        [t],
    );

    const filters: ServerTableFilter[] = [
        {
            key: 'status',
            label: t('fields.status'),
            // The default ("in stock") can't be cleared, so "all" is a choice.
            options: [
                {
                    value: 'in_stock',
                    label: t('warehouse.stock.statuses.in_stock'),
                },
                { value: 'sold', label: t('warehouse.stock.statuses.sold') },
                {
                    value: 'removed',
                    label: t('warehouse.stock.statuses.removed'),
                },
                { value: 'all', label: t('warehouse.stock.all_statuses') },
                ...(can('warehouse.delete')
                    ? [{ value: 'archived', label: t('status.archived') }]
                    : []),
            ],
        },
    ];

    const sortOptions: ServerSortOption[] = [
        {
            label: t('warehouse.stock.sort.newest'),
            sort: 'stocked_on',
            direction: 'desc',
        },
        {
            label: t('warehouse.stock.sort.oldest'),
            sort: 'stocked_on',
            direction: 'asc',
        },
        {
            label: t('warehouse.stock.sort.name'),
            sort: 'name',
            direction: 'asc',
        },
        {
            label: t('warehouse.stock.sort.quantity'),
            sort: 'quantity',
            direction: 'desc',
        },
    ];

    // The print shows exactly what the filters on screen select.
    const filtered = Array.isArray(table.filters) ? {} : table.filters;
    const printQuery = {
        ...(table.search ? { search: table.search } : {}),
        ...(table.sort ? { sort: table.sort, direction: table.direction } : {}),
        filter: filtered,
    };

    const newButton = can('warehouse.create') && (
        <Button onClick={() => setCreating(true)}>
            <Plus aria-hidden="true" />
            {t('warehouse.stock.new')}
        </Button>
    );

    return (
        <>
            <Head title={t('warehouse.tabs.stock')} />

            <PageContainer className="max-w-7xl">
                <PageHeader
                    title={t('modules.warehouse.title')}
                    description={t('modules.warehouse.description')}
                    actions={
                        <>
                            <PrintMenu
                                actions={[
                                    {
                                        label: t('print.stock_list'),
                                        url: (query) =>
                                            printStock.url({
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

                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <WarehouseTabs current="stock" />
                    <p className="flex items-baseline gap-1.5 text-sm">
                        <span className="text-base font-semibold tabular">
                            {unitsInStock}
                        </span>
                        <span className="text-muted-foreground">
                            {t('warehouse.stock.units_in_stock')}
                        </span>
                    </p>
                </div>

                <ServerDataTable
                    columns={columns}
                    rows={items}
                    state={table}
                    url={index.url()}
                    only={['items', 'table', 'units_in_stock']}
                    label={t('warehouse.tabs.stock')}
                    searchPlaceholder={t('warehouse.stock.search_placeholder')}
                    filters={filters}
                    sortOptions={sortOptions}
                    rowHref={(item) => show.url(item.id)}
                    getRowId={(item) => String(item.id)}
                    grid={(rows) => (
                        <CardGrid label={t('warehouse.tabs.stock')}>
                            {rows.map((item) => (
                                <li key={item.id}>
                                    <StockItemCard item={item} />
                                </li>
                            ))}
                        </CardGrid>
                    )}
                    emptyIcon={Boxes}
                    emptyTitle={t('warehouse.stock.empty_title')}
                    emptyDescription={t('warehouse.stock.empty_description')}
                    emptyAction={newButton}
                />
            </PageContainer>

            {can('warehouse.create') && (
                <StockItemSheet open={creating} onOpenChange={setCreating} />
            )}
        </>
    );
}
