import { Head, Link } from '@inertiajs/react';
import { Plus, Users } from 'lucide-react';
import { useMemo, useState } from 'react';
import { createDataTableColumnHelper } from '@/components/data-table/features';
import { ServerDataTable } from '@/components/data-table/server-data-table';
import type { ServerTableFilter } from '@/components/data-table/server-data-table';
import { EmployeeSheet } from '@/components/employees/employee-sheet';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PhoneLink } from '@/components/phone-link';
import { StatusBadge } from '@/components/status-badge';
import { SupplierStatusBadge } from '@/components/suppliers/supplier-status-badge';
import { Button } from '@/components/ui/button';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { index, show } from '@/routes/employees';
import type { Employee, Paginated, TableState } from '@/types';

type EmployeesIndexProps = {
    employees: Paginated<Employee>;
    table: TableState;
};

const column = createDataTableColumnHelper<Employee>();

function EmployeeRowStatus({ employee }: { employee: Employee }) {
    const { t } = useTranslation();

    return employee.deleted_at ? (
        <StatusBadge variant="neutral">{t('status.archived')}</StatusBadge>
    ) : (
        <SupplierStatusBadge active={employee.is_active} />
    );
}

export default function EmployeesIndex({
    employees,
    table,
}: EmployeesIndexProps) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const [creating, setCreating] = useState(false);

    const columns = useMemo(
        () =>
            column.columns([
                column.accessor('full_name', {
                    id: 'name',
                    header: t('fields.full_name'),
                    cell: ({ row }) => (
                        <div className="min-w-40">
                            <Link
                                href={show(row.original.id)}
                                className="touch-hitbox font-medium text-foreground underline-offset-4 outline-none hover:underline focus-visible:underline"
                            >
                                <bdi>{row.original.full_name}</bdi>
                            </Link>
                            {(row.original.deleted_at ||
                                !row.original.is_active) && (
                                <div className="mt-1 sm:hidden">
                                    <EmployeeRowStatus
                                        employee={row.original}
                                    />
                                </div>
                            )}
                        </div>
                    ),
                }),
                column.display({
                    id: 'phone',
                    header: t('fields.phone'),
                    cell: ({ row }) => <PhoneLink phone={row.original.phone} />,
                }),
                column.accessor('is_active', {
                    id: 'status',
                    header: t('fields.status'),
                    cell: ({ row }) => (
                        <EmployeeRowStatus employee={row.original} />
                    ),
                    meta: { hideBelow: 'sm' },
                }),
            ]),
        [t],
    );

    const filters: ServerTableFilter[] = [
        {
            key: 'status',
            label: t('fields.status'),
            allLabel: t('table.all_statuses'),
            options: [
                { value: 'active', label: t('status.active') },
                { value: 'inactive', label: t('status.inactive') },
                ...(can('employees.manage')
                    ? [{ value: 'archived', label: t('status.archived') }]
                    : []),
            ],
        },
    ];

    const newButton = can('employees.manage') && (
        <Button onClick={() => setCreating(true)}>
            <Plus aria-hidden="true" />
            {t('employees.new')}
        </Button>
    );

    return (
        <>
            <Head title={t('modules.employees.title')} />

            <PageContainer>
                <PageHeader
                    title={t('modules.employees.title')}
                    description={t('modules.employees.description')}
                    actions={newButton}
                />

                <ServerDataTable
                    columns={columns}
                    rows={employees}
                    state={table}
                    url={index.url()}
                    only={['employees', 'table']}
                    label={t('modules.employees.title')}
                    searchPlaceholder={t('employees.search_placeholder')}
                    filters={filters}
                    rowHref={(employee) => show.url(employee.id)}
                    getRowId={(employee) => String(employee.id)}
                    emptyIcon={Users}
                    emptyTitle={t('employees.empty_title')}
                    emptyDescription={t('employees.empty_description')}
                    emptyAction={newButton}
                />
            </PageContainer>

            <EmployeeSheet open={creating} onOpenChange={setCreating} />
        </>
    );
}
