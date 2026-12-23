import { Head, Link } from '@inertiajs/react';
import { Plus, Sofa } from 'lucide-react';
import { useMemo, useState } from 'react';
import { createDataTableColumnHelper } from '@/components/data-table/features';
import { ServerDataTable } from '@/components/data-table/server-data-table';
import type {
    ServerSortOption,
    ServerTableFilter,
} from '@/components/data-table/server-data-table';
import { CatalogImage } from '@/components/images/catalog-image';
import { CardGrid, ModelCard } from '@/components/models/model-card';
import { ModelPrice } from '@/components/models/model-price';
import { ModelSheet } from '@/components/models/model-sheet';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { useAuth } from '@/hooks/use-auth';
import { useCatalog } from '@/hooks/use-catalog';
import { useTranslation } from '@/hooks/use-translation';
import { modelPrice } from '@/lib/catalog';
import { formatNumber } from '@/lib/format';
import { index, show } from '@/routes/models';
import type { FurnitureModel, Paginated, TableState } from '@/types';

type ModelsIndexProps = {
    models: Paginated<FurnitureModel>;
    table: TableState;
};

const column = createDataTableColumnHelper<FurnitureModel>();

export default function ModelsIndex({ models, table }: ModelsIndexProps) {
    const { t } = useTranslation();
    const { categories, categoryName } = useCatalog();
    const { can, seesPrices } = useAuth();
    const [creating, setCreating] = useState(false);

    const columns = useMemo(
        () =>
            column.columns([
                column.accessor('name', {
                    header: t('fields.model_name'),
                    cell: ({ row }) => (
                        <div className="flex min-w-48 items-center gap-3">
                            <CatalogImage
                                image={row.original.photo}
                                alt=""
                                className="size-11 shrink-0 rounded-md"
                            />
                            <div className="min-w-0">
                                <Link
                                    href={show(row.original.id)}
                                    className="touch-hitbox font-medium text-foreground underline-offset-4 outline-none hover:underline focus-visible:underline"
                                >
                                    {row.original.name}
                                </Link>
                                <p className="text-xs text-muted-foreground sm:hidden">
                                    {categoryName(row.original.category)}
                                </p>
                            </div>
                        </div>
                    ),
                }),
                column.accessor('category', {
                    header: t('fields.category'),
                    cell: ({ getValue }) => categoryName(getValue()),
                    meta: { hideBelow: 'sm' },
                }),
                ...(seesPrices
                    ? [
                          column.accessor(
                              (model) => modelPrice(model, 'retail') ?? '',
                              {
                                  id: 'price',
                                  header: t('fields.price'),
                                  cell: ({ row }) => (
                                      <ModelPrice
                                          model={row.original}
                                          className="font-medium"
                                      />
                                  ),
                                  meta: { align: 'end' as const },
                              },
                          ),
                      ]
                    : []),
                column.display({
                    id: 'pieces',
                    header: t('fields.pieces'),
                    cell: ({ row }) => (
                        <span className="text-muted-foreground tabular">
                            {formatNumber(row.original.pieces_count ?? 0)}
                        </span>
                    ),
                    meta: { align: 'end', hideBelow: 'md' },
                }),
                column.display({
                    id: 'status',
                    header: t('fields.status'),
                    cell: ({ row }) =>
                        row.original.deleted_at ? (
                            <StatusBadge variant="neutral">
                                {t('status.archived')}
                            </StatusBadge>
                        ) : (
                            <StatusBadge
                                variant={
                                    row.original.is_active
                                        ? 'success'
                                        : 'neutral'
                                }
                            >
                                {t(
                                    row.original.is_active
                                        ? 'status.active'
                                        : 'status.inactive',
                                )}
                            </StatusBadge>
                        ),
                    meta: { hideBelow: 'sm' },
                }),
            ]),
        [t, categoryName, seesPrices],
    );

    const filters: ServerTableFilter[] = [
        {
            key: 'category',
            label: t('fields.category'),
            allLabel: t('models.all_categories'),
            options: categories.map((category) => ({
                value: category.key,
                label: category.name,
            })),
        },
        {
            key: 'status',
            label: t('fields.status'),
            allLabel: t('table.all_statuses'),
            options: [
                { value: 'active', label: t('status.active') },
                { value: 'inactive', label: t('status.inactive') },
                ...(can('models.delete')
                    ? [{ value: 'archived', label: t('status.archived') }]
                    : []),
            ],
        },
    ];

    const sortOptions: ServerSortOption[] = [
        { label: t('models.sort.name'), sort: 'name', direction: 'asc' },
        ...(seesPrices
            ? [
                  {
                      label: t('models.sort.price_low'),
                      sort: 'price',
                      direction: 'asc' as const,
                  },
                  {
                      label: t('models.sort.price_high'),
                      sort: 'price',
                      direction: 'desc' as const,
                  },
              ]
            : []),
        { label: t('models.sort.newest'), sort: 'created', direction: 'desc' },
    ];

    const newButton = can('models.create') && (
        <Button onClick={() => setCreating(true)}>
            <Plus aria-hidden="true" />
            {t('models.new')}
        </Button>
    );

    return (
        <>
            <Head title={t('modules.models.title')} />

            <PageContainer className="max-w-7xl">
                <PageHeader
                    title={t('modules.models.title')}
                    description={t('modules.models.description')}
                    actions={newButton}
                />

                <ServerDataTable
                    columns={columns}
                    rows={models}
                    state={table}
                    url={index.url()}
                    only={['models', 'table']}
                    label={t('modules.models.title')}
                    searchPlaceholder={t('models.search_placeholder')}
                    filters={filters}
                    sortOptions={sortOptions}
                    rowHref={(model) => show.url(model.id)}
                    getRowId={(model) => String(model.id)}
                    grid={(rows) => (
                        <CardGrid label={t('modules.models.title')}>
                            {rows.map((model) => (
                                <li key={model.id}>
                                    <ModelCard model={model} />
                                </li>
                            ))}
                        </CardGrid>
                    )}
                    emptyIcon={Sofa}
                    emptyTitle={t('models.empty_title')}
                    emptyDescription={t('models.empty_description')}
                    emptyAction={newButton}
                />
            </PageContainer>

            <ModelSheet open={creating} onOpenChange={setCreating} />
        </>
    );
}
