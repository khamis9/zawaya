import { Head, Link } from '@inertiajs/react';
import { Boxes, Plus } from 'lucide-react';
import { useMemo, useState } from 'react';
import { createDataTableColumnHelper } from '@/components/data-table/features';
import { ServerDataTable } from '@/components/data-table/server-data-table';
import type {
    ServerSortOption,
    ServerTableFilter,
} from '@/components/data-table/server-data-table';
import { CatalogImage } from '@/components/images/catalog-image';
import { CardGrid } from '@/components/models/model-card';
import { Money } from '@/components/money';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { SupplierItemActions } from '@/components/supplier-items/supplier-item-actions';
import { SupplierItemCard } from '@/components/supplier-items/supplier-item-card';
import { SupplierItemSheet } from '@/components/supplier-items/supplier-item-sheet';
import { Button } from '@/components/ui/button';
import { useAuth } from '@/hooks/use-auth';
import { useCatalog } from '@/hooks/use-catalog';
import { useTranslation } from '@/hooks/use-translation';
import { index } from '@/routes/supplier-items';
import { show as supplierShow } from '@/routes/suppliers';
import type { Paginated, Reference, SupplierItem, TableState } from '@/types';

type SupplierItemsIndexProps = {
    items: Paginated<SupplierItem>;
    table: TableState;
    suppliers?: Reference[];
};

const column = createDataTableColumnHelper<SupplierItem>();

export default function SupplierItemsIndex({
    items,
    table,
    suppliers = [],
}: SupplierItemsIndexProps) {
    const { t } = useTranslation();
    const { categories, categoryName } = useCatalog();
    const { can, seesPrices } = useAuth();
    const [creating, setCreating] = useState(false);
    const seesBuyPrice = can('models.view_cost') || can('supplier_orders.view');
    const seesSalePrices = seesPrices;

    const columns = useMemo(
        () =>
            column.columns([
                column.accessor('name', {
                    header: t('fields.item_name'),
                    cell: ({ row }) => (
                        <div className="flex min-w-48 items-center gap-3">
                            <CatalogImage
                                image={row.original.images?.[0] ?? null}
                                alt=""
                                className="size-11 shrink-0 rounded-md"
                            />
                            <div className="min-w-0">
                                <bdi className="font-medium">
                                    {row.original.name}
                                </bdi>
                                {row.original.category && (
                                    <p className="text-xs text-muted-foreground">
                                        {categoryName(row.original.category)}
                                    </p>
                                )}
                            </div>
                        </div>
                    ),
                }),
                column.accessor((item) => item.supplier?.name ?? '', {
                    id: 'supplier',
                    header: t('fields.supplier'),
                    cell: ({ row }) =>
                        row.original.supplier && can('suppliers.view') ? (
                            <Link
                                href={supplierShow(row.original.supplier.id)}
                                className="touch-hitbox text-caramel-ink underline-offset-4 hover:underline"
                            >
                                <bdi>{row.original.supplier.name}</bdi>
                            </Link>
                        ) : (
                            <bdi>{row.original.supplier?.name}</bdi>
                        ),
                }),
                ...(seesBuyPrice
                    ? [
                          column.display({
                              id: 'buy_price',
                              header: t('fields.buy_price'),
                              cell: ({ row }) =>
                                  row.original.buy_price && (
                                      <Money amount={row.original.buy_price} />
                                  ),
                              meta: { align: 'end' as const },
                          }),
                      ]
                    : []),
                ...(seesSalePrices
                    ? [
                          column.display({
                              id: 'retail_price',
                              header: t('fields.retail_price'),
                              cell: ({ row }) =>
                                  row.original.retail_price && (
                                      <Money
                                          amount={row.original.retail_price}
                                      />
                                  ),
                              meta: { align: 'end' as const },
                          }),
                      ]
                    : []),
                column.display({
                    id: 'actions',
                    header: '',
                    cell: ({ row }) => (
                        <SupplierItemActions item={row.original} />
                    ),
                    meta: { align: 'end' },
                }),
            ]),
        [t, categoryName, can, seesBuyPrice, seesSalePrices],
    );

    const filters: ServerTableFilter[] = [
        {
            key: 'supplier',
            label: t('fields.supplier'),
            options: suppliers.map((supplier) => ({
                value: String(supplier.id),
                label: supplier.name,
            })),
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
        ...(can('supplier_items.delete')
            ? [
                  {
                      key: 'status',
                      label: t('fields.status'),
                      options: [
                          { value: 'active', label: t('status.active') },
                          { value: 'archived', label: t('status.archived') },
                          {
                              value: 'all',
                              label: t('supplier_items.status_all'),
                          },
                      ],
                  },
              ]
            : []),
    ];

    const sortOptions: ServerSortOption[] = [
        { label: t('models.sort.name'), sort: 'name', direction: 'asc' },
        { label: t('models.sort.newest'), sort: 'created', direction: 'desc' },
    ];

    const newButton = can('supplier_items.create') && (
        <Button onClick={() => setCreating(true)}>
            <Plus aria-hidden="true" />
            {t('supplier_items.new')}
        </Button>
    );

    return (
        <>
            <Head title={t('modules.supplier_items.title')} />

            <PageContainer className="max-w-7xl">
                <PageHeader
                    title={t('modules.supplier_items.title')}
                    description={t('modules.supplier_items.description')}
                    actions={newButton}
                />

                <ServerDataTable
                    columns={columns}
                    rows={items}
                    state={table}
                    url={index.url()}
                    only={['items', 'table']}
                    label={t('modules.supplier_items.title')}
                    searchPlaceholder={t('supplier_items.search_placeholder')}
                    filters={filters}
                    sortOptions={sortOptions}
                    getRowId={(item) => String(item.id)}
                    grid={(rows) => (
                        <CardGrid label={t('modules.supplier_items.title')}>
                            {rows.map((item) => (
                                <li key={item.id}>
                                    <SupplierItemCard item={item} />
                                </li>
                            ))}
                        </CardGrid>
                    )}
                    emptyIcon={Boxes}
                    emptyTitle={t('supplier_items.empty_title')}
                    emptyDescription={t('supplier_items.empty_description')}
                    emptyAction={newButton}
                />
            </PageContainer>

            {can('supplier_items.create') && (
                <SupplierItemSheet open={creating} onOpenChange={setCreating} />
            )}
        </>
    );
}
