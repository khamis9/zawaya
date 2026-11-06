import { Head, Link } from '@inertiajs/react';
import { Plus, Users } from 'lucide-react';
import { useMemo, useState } from 'react';
import { CustomerSheet } from '@/components/customers/customer-sheet';
import { CustomerTypeBadge } from '@/components/customers/customer-type-badge';
import { createDataTableColumnHelper } from '@/components/data-table/features';
import { ServerDataTable } from '@/components/data-table/server-data-table';
import type { ServerTableFilter } from '@/components/data-table/server-data-table';
import { DateDisplay } from '@/components/date-display';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PhoneLink } from '@/components/phone-link';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { index, show } from '@/routes/customers';
import type { Area, Customer, Paginated, TableState } from '@/types';

type CustomersIndexProps = {
    customers: Paginated<Customer>;
    table: TableState;
    areas: Area[];
};

const column = createDataTableColumnHelper<Customer>();

export default function CustomersIndex({
    customers,
    table,
    areas,
}: CustomersIndexProps) {
    const { t } = useTranslation();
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
                            {row.original.company_name && (
                                <p className="truncate text-xs text-muted-foreground">
                                    {row.original.company_name}
                                </p>
                            )}
                            <div
                                className={cn(
                                    'mt-1 flex flex-wrap gap-1.5',
                                    !row.original.deleted_at && 'sm:hidden',
                                )}
                            >
                                {/* On phones the type column is hidden, so the type shows here. */}
                                <CustomerTypeBadge
                                    type={row.original.type}
                                    className="sm:hidden"
                                />
                                {row.original.deleted_at && (
                                    <StatusBadge variant="neutral">
                                        {t('status.archived')}
                                    </StatusBadge>
                                )}
                            </div>
                        </div>
                    ),
                }),
                column.display({
                    id: 'phones',
                    header: t('fields.phone'),
                    cell: ({ row }) => (
                        <div className="flex flex-col items-start">
                            <PhoneLink phone={row.original.phone} />
                            {row.original.phone_secondary && (
                                <PhoneLink
                                    phone={row.original.phone_secondary}
                                    className="text-xs text-muted-foreground"
                                />
                            )}
                        </div>
                    ),
                }),
                column.accessor((customer) => customer.area?.name ?? '', {
                    id: 'area',
                    header: t('fields.area'),
                    meta: { hideBelow: 'sm' },
                }),
                column.accessor('type', {
                    header: t('fields.type'),
                    cell: ({ getValue }) => (
                        <CustomerTypeBadge type={getValue()} />
                    ),
                    meta: { hideBelow: 'sm' },
                }),
                column.accessor('created_at', {
                    id: 'created',
                    header: t('fields.created_at'),
                    cell: ({ getValue }) => (
                        <DateDisplay
                            value={getValue()}
                            className="text-muted-foreground"
                        />
                    ),
                    meta: { hideBelow: 'md' },
                }),
            ]),
        [t],
    );

    const filters: ServerTableFilter[] = [
        {
            key: 'type',
            label: t('fields.customer_type'),
            allLabel: t('customers.all_types'),
            options: [
                { value: 'retail', label: t('customers.types.retail') },
                { value: 'wholesale', label: t('customers.types.wholesale') },
            ],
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
        ...(can('customers.delete')
            ? [
                  {
                      key: 'status',
                      label: t('fields.status'),
                      allLabel: t('status.active'),
                      options: [
                          { value: 'archived', label: t('status.archived') },
                      ],
                  },
              ]
            : []),
    ];

    const newButton = can('customers.create') && (
        <Button onClick={() => setCreating(true)}>
            <Plus aria-hidden="true" />
            {t('customers.new')}
        </Button>
    );

    return (
        <>
            <Head title={t('modules.customers.title')} />

            <PageContainer>
                <PageHeader
                    title={t('modules.customers.title')}
                    description={t('modules.customers.description')}
                    actions={newButton}
                />

                <ServerDataTable
                    columns={columns}
                    rows={customers}
                    state={table}
                    url={index.url()}
                    only={['customers', 'table']}
                    label={t('modules.customers.title')}
                    searchPlaceholder={t('customers.search_placeholder')}
                    filters={filters}
                    rowHref={(customer) => show.url(customer.id)}
                    getRowId={(customer) => String(customer.id)}
                    emptyIcon={Users}
                    emptyTitle={t('customers.empty_title')}
                    emptyDescription={t('customers.empty_description')}
                    emptyAction={newButton}
                />
            </PageContainer>

            <CustomerSheet open={creating} onOpenChange={setCreating} />
        </>
    );
}
