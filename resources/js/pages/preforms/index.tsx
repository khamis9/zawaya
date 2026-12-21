import { Head, Link } from '@inertiajs/react';
import { Plus, ReceiptText } from 'lucide-react';
import { useMemo } from 'react';
import { createDataTableColumnHelper } from '@/components/data-table/features';
import { ServerDataTable } from '@/components/data-table/server-data-table';
import type { ServerTableFilter } from '@/components/data-table/server-data-table';
import { DateDisplay } from '@/components/date-display';
import { Money } from '@/components/money';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PhoneLink } from '@/components/phone-link';
import { RemainingAmount } from '@/components/preforms/remaining-amount';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { create, index, show } from '@/routes/preforms';
import type { Area, Paginated, Preform, Reference, TableState } from '@/types';

type PreformsIndexProps = {
    preforms: Paginated<Preform>;
    table: TableState;
    areas: Area[];
    sellers: Reference[];
};

const column = createDataTableColumnHelper<Preform>();

export default function PreformsIndex({
    preforms,
    table,
    areas,
    sellers,
}: PreformsIndexProps) {
    const { t } = useTranslation();
    const { can, hasRole } = useAuth();
    // Money is the factory's view's blind spot (the server omits it there too).
    const seesMoney = can('preforms.view') && !hasRole('factory');

    const columns = useMemo(
        () =>
            column.columns([
                column.accessor('number', {
                    header: t('fields.number'),
                    cell: ({ row }) => (
                        <Link
                            href={show(row.original.id)}
                            className="touch-hitbox font-semibold text-foreground tabular underline-offset-4 outline-none hover:underline focus-visible:underline"
                        >
                            #{row.original.number}
                        </Link>
                    ),
                }),
                column.accessor((preform) => preform.customer?.name ?? '', {
                    id: 'customer',
                    header: t('fields.customer'),
                    cell: ({ row }) => (
                        <div className="min-w-36">
                            <p className="font-medium">
                                <bdi>{row.original.customer?.name}</bdi>
                            </p>
                            {/* On phones the status column is hidden, so it shows here. */}
                            <StatusBadge
                                status={row.original.status}
                                className="mt-1 sm:hidden"
                            />
                        </div>
                    ),
                }),
                column.display({
                    id: 'phone',
                    header: t('fields.phone'),
                    cell: ({ row }) =>
                        row.original.customer && (
                            <PhoneLink phone={row.original.customer.phone} />
                        ),
                    meta: { hideBelow: 'md' },
                }),
                column.accessor(
                    (preform) => preform.customer?.area?.name ?? '',
                    {
                        id: 'area',
                        header: t('fields.area'),
                        enableSorting: false,
                        meta: { hideBelow: 'lg' },
                    },
                ),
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
                    cell: ({ getValue }) => <DateDisplay value={getValue()} />,
                    meta: { hideBelow: 'sm' },
                }),
                ...(seesMoney
                    ? [
                          column.accessor('total', {
                              header: t('fields.total'),
                              cell: ({ getValue }) => (
                                  <Money
                                      amount={getValue()}
                                      className="font-medium"
                                  />
                              ),
                              meta: { align: 'end' },
                          }),
                          column.accessor('remaining', {
                              header: t('fields.remaining'),
                              cell: ({ row }) => (
                                  <RemainingAmount preform={row.original} />
                              ),
                              meta: { align: 'end', hideBelow: 'sm' },
                          }),
                      ]
                    : []),
                column.accessor('status', {
                    header: t('fields.status'),
                    enableSorting: false,
                    cell: ({ getValue }) => <StatusBadge status={getValue()} />,
                    meta: { hideBelow: 'sm' },
                }),
                column.accessor((preform) => preform.seller?.name ?? '', {
                    id: 'seller',
                    header: t('fields.seller'),
                    enableSorting: false,
                    meta: { hideBelow: 'lg' },
                }),
            ]),
        [t, seesMoney],
    );

    const filters: ServerTableFilter[] = [
        {
            key: 'seller',
            label: t('fields.seller'),
            allLabel: t('preforms.all_sellers'),
            options: sellers.map((seller) => ({
                value: String(seller.id),
                label: seller.name,
            })),
        },
        {
            key: 'area',
            label: t('fields.area'),
            allLabel: t('customers.all_areas'),
            options: areas.map((area) => ({
                value: String(area.id),
                label: area.name,
            })),
        },
    ];

    const newButton = can('preforms.create') && (
        <Button asChild>
            <Link href={create()}>
                <Plus aria-hidden="true" />
                {t('preforms.new')}
            </Link>
        </Button>
    );

    const currentTab = Array.isArray(table.filters)
        ? 'active'
        : (table.filters.status ?? 'active');

    return (
        <>
            <Head title={t('modules.preforms.title')} />

            <PageContainer className="max-w-7xl">
                <PageHeader
                    title={t('modules.preforms.title')}
                    description={t('modules.preforms.description')}
                    actions={newButton}
                />

                <ServerDataTable
                    columns={columns}
                    rows={preforms}
                    state={table}
                    url={index.url()}
                    only={['preforms', 'table']}
                    label={t('modules.preforms.title')}
                    searchPlaceholder={t('preforms.search_placeholder')}
                    filters={filters}
                    dateRanges={[
                        {
                            from: 'delivery_from',
                            to: 'delivery_to',
                            label: t('fields.delivery_date'),
                        },
                    ]}
                    tabs={{
                        key: 'status',
                        options: [
                            { value: 'active', label: t('status.active') },
                            { value: 'pending', label: t('status.pending') },
                            { value: 'archived', label: t('status.archived') },
                            {
                                value: 'cancelled',
                                label: t('status.cancelled'),
                            },
                            { value: 'all', label: t('preforms.all_tab') },
                            ...(can('preforms.delete')
                                ? [
                                      {
                                          value: 'deleted',
                                          label: t('preforms.deleted_tab'),
                                      },
                                  ]
                                : []),
                        ],
                    }}
                    rowHref={(preform) => show.url(preform.id)}
                    getRowId={(preform) => String(preform.id)}
                    emptyIcon={ReceiptText}
                    emptyTitle={
                        currentTab === 'active'
                            ? t('preforms.empty_title')
                            : t('preforms.empty_tab_title')
                    }
                    emptyDescription={
                        currentTab === 'active'
                            ? t('preforms.empty_description')
                            : t('preforms.empty_tab_description')
                    }
                    emptyAction={
                        currentTab === 'active' ? newButton : undefined
                    }
                />
            </PageContainer>
        </>
    );
}
