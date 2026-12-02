import { Head, Link } from '@inertiajs/react';
import { Handshake, Plus } from 'lucide-react';
import { useMemo, useState } from 'react';
import { createDataTableColumnHelper } from '@/components/data-table/features';
import { ServerDataTable } from '@/components/data-table/server-data-table';
import type { ServerTableFilter } from '@/components/data-table/server-data-table';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Money } from '@/components/money';
import { PhoneLink } from '@/components/phone-link';
import { StatusBadge } from '@/components/status-badge';
import { CategoryList } from '@/components/suppliers/category-list';
import { SupplierSheet } from '@/components/suppliers/supplier-sheet';
import { SupplierStatusBadge } from '@/components/suppliers/supplier-status-badge';
import { Button } from '@/components/ui/button';
import { useAuth } from '@/hooks/use-auth';
import { useCatalog } from '@/hooks/use-catalog';
import { useTranslation } from '@/hooks/use-translation';
import { index, show } from '@/routes/suppliers';
import type { Paginated, Supplier, TableState } from '@/types';

type SuppliersIndexProps = {
    suppliers: Paginated<Supplier>;
    table: TableState;
};

const column = createDataTableColumnHelper<Supplier>();

function SupplierRowStatus({ supplier }: { supplier: Supplier }) {
    const { t } = useTranslation();

    return supplier.deleted_at ? (
        <StatusBadge variant="neutral">{t('status.archived')}</StatusBadge>
    ) : (
        <SupplierStatusBadge active={supplier.is_active} />
    );
}

export default function SuppliersIndex({
    suppliers,
    table,
}: SuppliersIndexProps) {
    const { t } = useTranslation();
    const { categories } = useCatalog();
    const { can } = useAuth();
    const [creating, setCreating] = useState(false);

    const columns = useMemo(
        () =>
            column.columns([
                column.accessor('name', {
                    header: t('fields.name'),
                    cell: ({ row }) => (
                        <div className="min-w-40">
                            <Link
                                href={show(row.original.id)}
                                className="touch-hitbox font-medium text-foreground underline-offset-4 outline-none hover:underline focus-visible:underline"
                            >
                                {row.original.name}
                            </Link>
                            {/* The contact column is hidden on phones; keep the person under the name. */}
                            {row.original.contact_person && (
                                <p className="truncate text-xs text-muted-foreground md:hidden">
                                    <bdi>{row.original.contact_person}</bdi>
                                </p>
                            )}
                            {row.original.area && (
                                <p className="truncate text-xs text-muted-foreground">
                                    {row.original.area.name}
                                </p>
                            )}
                            {/* On phones the status column is hidden; flag the exceptions here. */}
                            {(row.original.deleted_at ||
                                !row.original.is_active) && (
                                <div className="mt-1 sm:hidden">
                                    <SupplierRowStatus
                                        supplier={row.original}
                                    />
                                </div>
                            )}
                        </div>
                    ),
                }),
                column.accessor((supplier) => supplier.contact_person ?? '', {
                    id: 'contact',
                    header: t('fields.contact_person'),
                    meta: { hideBelow: 'md' },
                }),
                column.display({
                    id: 'phone',
                    header: t('fields.phone'),
                    cell: ({ row }) => <PhoneLink phone={row.original.phone} />,
                }),
                column.display({
                    id: 'categories',
                    header: t('fields.categories'),
                    cell: ({ row }) => (
                        <CategoryList
                            categories={row.original.categories}
                            note={row.original.categories_note}
                            limit={2}
                        />
                    ),
                    meta: { hideBelow: 'lg' },
                }),
                ...(can('supplier_orders.view')
                    ? [
                          column.accessor(
                              (supplier) => supplier.balance ?? '',
                              {
                                  id: 'balance',
                                  header: t('suppliers.balance'),
                                  cell: ({ row }) => (
                                      <Money
                                          amount={row.original.balance}
                                          className="font-medium"
                                      />
                                  ),
                              },
                          ),
                      ]
                    : []),
                column.accessor('is_active', {
                    id: 'status',
                    header: t('fields.status'),
                    cell: ({ row }) => (
                        <SupplierRowStatus supplier={row.original} />
                    ),
                    meta: { hideBelow: 'sm' },
                }),
            ]),
        [t, can],
    );

    const filters: ServerTableFilter[] = [
        {
            key: 'category',
            label: t('fields.categories'),
            allLabel: t('suppliers.all_categories'),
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
                ...(can('suppliers.delete')
                    ? [{ value: 'archived', label: t('status.archived') }]
                    : []),
            ],
        },
        // The balance column is only there for people who see supplier orders.
        ...(can('supplier_orders.view')
            ? [
                  {
                      key: 'balance',
                      label: t('suppliers.balance'),
                      allLabel: t('suppliers.any_balance'),
                      options: [
                          { value: 'owing', label: t('suppliers.owing') },
                      ],
                  },
              ]
            : []),
    ];

    const newButton = can('suppliers.create') && (
        <Button onClick={() => setCreating(true)}>
            <Plus aria-hidden="true" />
            {t('suppliers.new')}
        </Button>
    );

    return (
        <>
            <Head title={t('modules.suppliers.title')} />

            <PageContainer>
                <PageHeader
                    title={t('modules.suppliers.title')}
                    description={t('modules.suppliers.description')}
                    actions={newButton}
                />

                <ServerDataTable
                    columns={columns}
                    rows={suppliers}
                    state={table}
                    url={index.url()}
                    only={['suppliers', 'table']}
                    label={t('modules.suppliers.title')}
                    searchPlaceholder={t('suppliers.search_placeholder')}
                    filters={filters}
                    rowHref={(supplier) => show.url(supplier.id)}
                    getRowId={(supplier) => String(supplier.id)}
                    emptyIcon={Handshake}
                    emptyTitle={t('suppliers.empty_title')}
                    emptyDescription={t('suppliers.empty_description')}
                    emptyAction={newButton}
                />
            </PageContainer>

            <SupplierSheet open={creating} onOpenChange={setCreating} />
        </>
    );
}
