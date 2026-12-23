import { Head, Link } from '@inertiajs/react';
import { MoreHorizontal, Plus, Store } from 'lucide-react';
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
import { Money } from '@/components/money';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PrintMenu } from '@/components/print-menu';
import {
    DisplayItemCard,
    useDisplayStatusActions,
} from '@/components/showroom-display/display-item-card';
import { DisplayItemSheet } from '@/components/showroom-display/display-item-sheet';
import { DisplayStatusBadge } from '@/components/showroom-display/display-status-badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useAuth } from '@/hooks/use-auth';
import { useCatalog } from '@/hooks/use-catalog';
import { useTranslation } from '@/hooks/use-translation';
import { QuantityMark } from '@/components/showroom-display/quantity-mark';
import { displayedSummary, displayItemName } from '@/lib/catalog';
import { showroomPriceList } from '@/routes/print';
import { index, show } from '@/routes/showroom-display';
import type { Paginated, ShowroomDisplayItem, TableState } from '@/types';

type ShowroomDisplayIndexProps = {
    items: Paginated<ShowroomDisplayItem>;
    table: TableState;
};

const column = createDataTableColumnHelper<ShowroomDisplayItem>();

function RowActions({ item }: { item: ShowroomDisplayItem }) {
    const { t } = useTranslation();
    const { items, dialog } = useDisplayStatusActions(item);

    if (items.length === 0) {
        return null;
    }

    return (
        <>
            <DropdownMenu modal={false}>
                <DropdownMenuTrigger asChild>
                    <Button variant="ghost" size="icon-sm">
                        <MoreHorizontal aria-hidden="true" />
                        <span className="sr-only">
                            {t('common.actions_for', {
                                name: displayItemName(item),
                            })}
                        </span>
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="min-w-48">
                    {items}
                </DropdownMenuContent>
            </DropdownMenu>
            {dialog}
        </>
    );
}

export default function ShowroomDisplayIndex({
    items,
    table,
}: ShowroomDisplayIndexProps) {
    const { t } = useTranslation();
    const { categories } = useCatalog();
    const { can, hasRole } = useAuth();
    // A display price is money: the factory role never sees it.
    const seesPrices = !hasRole('factory');
    const [creating, setCreating] = useState(false);

    const columns = useMemo(
        () =>
            column.columns([
                column.accessor((item) => displayItemName(item), {
                    id: 'model',
                    header: t('fields.model'),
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
                                    {displayItemName(row.original)}
                                </Link>
                                <QuantityMark item={row.original} />
                                {!row.original.model &&
                                    row.original.supplier_item && (
                                        <p className="truncate text-xs text-muted-foreground">
                                            <bdi>
                                                {t(
                                                    'showroom_display.supplier_label',
                                                    {
                                                        name:
                                                            row.original
                                                                .supplier_item
                                                                .supplier
                                                                .name ?? '',
                                                    },
                                                )}
                                            </bdi>
                                        </p>
                                    )}
                                <p className="truncate text-xs text-muted-foreground">
                                    <bdi>
                                        {displayedSummary(row.original, t)}
                                    </bdi>
                                </p>
                            </div>
                        </div>
                    ),
                }),
                column.accessor((item) => item.color ?? '', {
                    id: 'color',
                    header: t('fields.color'),
                    enableSorting: false,
                    meta: { hideBelow: 'md' },
                }),
                ...(seesPrices
                    ? [
                          column.accessor('price', {
                              header: t('fields.display_price'),
                              cell: ({ getValue }) => (
                                  <Money
                                      amount={getValue()}
                                      className="font-medium"
                                  />
                              ),
                              meta: { align: 'end' as const },
                          }),
                      ]
                    : []),
                column.accessor('displayed_on', {
                    id: 'displayed',
                    header: t('fields.displayed_on'),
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
                        <div className="flex flex-col items-start gap-1">
                            <DisplayStatusBadge
                                status={row.original.status}
                                saleChannel={row.original.sale_channel}
                                archived={row.original.deleted_at !== null}
                            />
                            {row.original.status === 'sold' &&
                                row.original.sold_customer && (
                                    <span className="text-xs text-muted-foreground">
                                        <bdi>
                                            {row.original.sold_customer.name}
                                        </bdi>
                                    </span>
                                )}
                        </div>
                    ),
                    meta: { hideBelow: 'sm' },
                }),
                column.display({
                    id: 'actions',
                    header: () => (
                        <span className="sr-only">{t('common.actions')}</span>
                    ),
                    cell: ({ row }) => <RowActions item={row.original} />,
                    meta: { align: 'end', className: 'w-14' },
                }),
            ]),
        [t, seesPrices],
    );

    const filters: ServerTableFilter[] = [
        {
            key: 'status',
            label: t('fields.status'),
            options: [
                {
                    value: 'on_display',
                    label: t('showroom_display.statuses.on_display'),
                },
                { value: 'sold', label: t('showroom_display.statuses.sold') },
                {
                    value: 'removed',
                    label: t('showroom_display.statuses.removed'),
                },
                { value: 'all', label: t('showroom_display.all_statuses') },
                ...(can('showroom_display.delete')
                    ? [{ value: 'archived', label: t('status.archived') }]
                    : []),
            ],
        },
        {
            key: 'category',
            label: t('fields.category'),
            allLabel: t('models.all_categories'),
            options: categories.map((category) => ({
                value: category.key,
                label: category.name,
            })),
        },
    ];

    const sortOptions: ServerSortOption[] = [
        {
            label: t('showroom_display.sort.newest'),
            sort: 'displayed',
            direction: 'desc',
        },
        {
            label: t('showroom_display.sort.oldest'),
            sort: 'displayed',
            direction: 'asc',
        },
        ...(seesPrices
            ? [
                  {
                      label: t('showroom_display.sort.price_high'),
                      sort: 'price',
                      direction: 'desc' as const,
                  },
              ]
            : []),
        {
            label: t('showroom_display.sort.model'),
            sort: 'model',
            direction: 'asc',
        },
    ];

    const newButton = can('showroom_display.create') && (
        <Button onClick={() => setCreating(true)}>
            <Plus aria-hidden="true" />
            {t('showroom_display.new')}
        </Button>
    );

    return (
        <>
            <Head title={t('modules.showroom_display.title')} />

            <PageContainer className="max-w-7xl">
                <PageHeader
                    title={t('modules.showroom_display.title')}
                    description={t('modules.showroom_display.description')}
                    actions={
                        <>
                            {seesPrices && (
                                <PrintMenu
                                    actions={[
                                        {
                                            label: t('print.price_list'),
                                            url: (query) =>
                                                showroomPriceList.url({
                                                    query,
                                                }),
                                        },
                                    ]}
                                />
                            )}
                            {newButton}
                        </>
                    }
                />

                <ServerDataTable
                    columns={columns}
                    rows={items}
                    state={table}
                    url={index.url()}
                    only={['items', 'table']}
                    label={t('modules.showroom_display.title')}
                    searchPlaceholder={t('showroom_display.search_placeholder')}
                    filters={filters}
                    sortOptions={sortOptions}
                    rowHref={(item) => show.url(item.id)}
                    getRowId={(item) => String(item.id)}
                    grid={(rows) => (
                        <CardGrid label={t('modules.showroom_display.title')}>
                            {rows.map((item) => (
                                <li key={item.id}>
                                    <DisplayItemCard item={item} />
                                </li>
                            ))}
                        </CardGrid>
                    )}
                    emptyIcon={Store}
                    emptyTitle={t('showroom_display.empty_title')}
                    emptyDescription={t('showroom_display.empty_description')}
                    emptyAction={newButton}
                />
            </PageContainer>

            <DisplayItemSheet open={creating} onOpenChange={setCreating} />
        </>
    );
}
