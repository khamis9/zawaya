import { Head, Link } from '@inertiajs/react';
import { Plus, Wrench } from 'lucide-react';
import { useMemo, useState } from 'react';
import { createDataTableColumnHelper } from '@/components/data-table/features';
import { ServerDataTable } from '@/components/data-table/server-data-table';
import type { ServerTableFilter } from '@/components/data-table/server-data-table';
import { DateDisplay } from '@/components/date-display';
import { MaintenanceSheet } from '@/components/maintenance/maintenance-sheet';
import { MaintenanceStatusBadge } from '@/components/maintenance/maintenance-status-badge';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PhoneLink } from '@/components/phone-link';
import { PrintMenu } from '@/components/print-menu';
import { Button } from '@/components/ui/button';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { index, show } from '@/routes/maintenance';
import { maintenanceList as printList } from '@/routes/print';
import type { Area, MaintenanceRequest, Paginated, TableState } from '@/types';

type MaintenanceIndexProps = {
    requests: Paginated<MaintenanceRequest>;
    table: TableState;
    areas?: Area[];
};

const column = createDataTableColumnHelper<MaintenanceRequest>();

export default function MaintenanceIndex({
    requests,
    table,
    areas,
}: MaintenanceIndexProps) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const [creating, setCreating] = useState(false);

    // The paper form's columns: customer, phone, request date, visit date, area
    // and details; then the status.
    const columns = useMemo(
        () =>
            column.columns([
                column.accessor((request) => request.customer?.name ?? '', {
                    id: 'customer',
                    header: t('fields.customer'),
                    cell: ({ row }) => (
                        <div className="min-w-36">
                            <Link
                                href={show(row.original.id)}
                                className="touch-hitbox font-medium text-foreground underline-offset-4 outline-none hover:underline focus-visible:underline"
                            >
                                <bdi>{row.original.customer?.name}</bdi>
                            </Link>
                            {row.original.preform && (
                                <p className="text-xs text-muted-foreground tabular">
                                    #{row.original.preform.number}
                                </p>
                            )}
                            <MaintenanceStatusBadge
                                status={row.original.status}
                                archived={row.original.deleted_at !== null}
                                className="mt-1.5 lg:hidden"
                            />
                        </div>
                    ),
                }),
                column.accessor(
                    (request) => request.customer?.phone?.display ?? '',
                    {
                        id: 'phone',
                        header: t('fields.phone'),
                        enableSorting: false,
                        cell: ({ row }) =>
                            row.original.customer?.phone && (
                                <PhoneLink
                                    phone={row.original.customer.phone}
                                />
                            ),
                        meta: { hideBelow: 'lg' },
                    },
                ),
                column.accessor('requested_on', {
                    header: t('fields.request_date'),
                    cell: ({ getValue }) => (
                        <DateDisplay
                            value={getValue()}
                            className="text-muted-foreground"
                        />
                    ),
                    meta: { hideBelow: 'sm' },
                }),
                column.accessor((request) => request.visit_on ?? '', {
                    id: 'visit_on',
                    header: t('fields.visit_date'),
                    cell: ({ row }) =>
                        row.original.visit_on && (
                            <DateDisplay
                                value={row.original.visit_on}
                                className="font-medium"
                            />
                        ),
                    meta: { hideBelow: 'md' },
                }),
                column.accessor((request) => request.customer?.area ?? '', {
                    id: 'area',
                    header: t('fields.area'),
                    cell: ({ row }) =>
                        row.original.customer?.area && (
                            <bdi>{row.original.customer.area}</bdi>
                        ),
                    meta: { hideBelow: 'lg' },
                }),
                column.accessor('details', {
                    header: t('fields.details'),
                    enableSorting: false,
                    cell: ({ row }) => (
                        <p className="line-clamp-2 min-w-48 text-sm">
                            <bdi>{row.original.details}</bdi>
                        </p>
                    ),
                    meta: { hideBelow: 'lg' },
                }),
                column.accessor('status', {
                    header: t('fields.status'),
                    cell: ({ row }) => (
                        <MaintenanceStatusBadge
                            status={row.original.status}
                            archived={row.original.deleted_at !== null}
                        />
                    ),
                    meta: { hideBelow: 'lg' },
                }),
            ]),
        [t],
    );

    const filters: ServerTableFilter[] = [
        {
            key: 'status',
            label: t('fields.status'),
            // The default ("open and scheduled") can't be cleared, so "all" is a choice.
            options: [
                {
                    value: 'unfinished',
                    label: t('maintenance.status_unfinished'),
                },
                { value: 'open', label: t('maintenance.statuses.open') },
                {
                    value: 'scheduled',
                    label: t('maintenance.statuses.scheduled'),
                },
                { value: 'done', label: t('maintenance.statuses.done') },
                {
                    value: 'cancelled',
                    label: t('maintenance.statuses.cancelled'),
                },
                { value: 'all', label: t('maintenance.status_all') },
                ...(can('maintenance.delete')
                    ? [{ value: 'archived', label: t('status.archived') }]
                    : []),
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

    const newButton = can('maintenance.create') && (
        <Button onClick={() => setCreating(true)}>
            <Plus aria-hidden="true" />
            {t('maintenance.new')}
        </Button>
    );

    return (
        <>
            <Head title={t('modules.maintenance.title')} />

            <PageContainer className="max-w-7xl">
                <PageHeader
                    title={t('modules.maintenance.title')}
                    description={t('modules.maintenance.description')}
                    actions={
                        <>
                            <PrintMenu
                                actions={[
                                    {
                                        label: t('print.maintenance_list'),
                                        url: (query) =>
                                            printList.url({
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

                <ServerDataTable
                    columns={columns}
                    rows={requests}
                    state={table}
                    url={index.url()}
                    only={['requests', 'table', 'areas']}
                    label={t('modules.maintenance.title')}
                    searchPlaceholder={t('maintenance.search_placeholder')}
                    filters={filters}
                    dateRanges={[
                        {
                            from: 'from',
                            to: 'to',
                            label: t('fields.request_date'),
                        },
                    ]}
                    rowHref={(request) => show.url(request.id)}
                    getRowId={(request) => String(request.id)}
                    emptyIcon={Wrench}
                    emptyTitle={t('maintenance.empty_title')}
                    emptyDescription={t('maintenance.empty_description')}
                    emptyAction={newButton}
                />
            </PageContainer>

            {can('maintenance.create') && (
                <MaintenanceSheet open={creating} onOpenChange={setCreating} />
            )}
        </>
    );
}
