import { Head, Link } from '@inertiajs/react';
import {
    MoreHorizontal,
    ShieldCheck,
    UserPlus,
    UserRoundCheck,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { createDataTableColumnHelper } from '@/components/data-table/features';
import { ServerDataTable } from '@/components/data-table/server-data-table';
import type { ServerTableFilter } from '@/components/data-table/server-data-table';
import { DateDisplay } from '@/components/date-display';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { ImpersonateDialog } from '@/components/users/impersonate-dialog';
import { PasswordChanged } from '@/components/users/password-changed';
import { RoleBadge, UserStatusBadge } from '@/components/users/user-badges';
import { UserSheet } from '@/components/users/user-sheet';
import { UsersNav } from '@/components/users/users-nav';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { ROLES } from '@/lib/permissions';
import { index, show } from '@/routes/admin/users';
import type {
    ManagedUser,
    Paginated,
    PasswordRules,
    TableState,
} from '@/types';

type UsersIndexProps = {
    users: Paginated<ManagedUser>;
    table: TableState;
    password_rules: PasswordRules;
};

const column = createDataTableColumnHelper<ManagedUser>();

export default function UsersIndex({
    users,
    table,
    password_rules: passwordRules,
}: UsersIndexProps) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const [creating, setCreating] = useState(false);
    const [impersonating, setImpersonating] = useState<ManagedUser | null>(
        null,
    );
    const showPasswordChanged = table.columns.includes('password_changed');
    const hasRowActions = users.data.some((user) => user.can_impersonate);

    const columns = useMemo(
        () =>
            column.columns([
                column.accessor('name', {
                    header: t('fields.name'),
                    cell: ({ row }) => (
                        <div className="min-w-40">
                            <span className="flex items-center gap-2">
                                <Link
                                    href={show(row.original.id)}
                                    className="touch-hitbox font-medium text-foreground underline-offset-4 outline-none hover:underline focus-visible:underline"
                                >
                                    {row.original.name}
                                </Link>
                                {row.original.is_current && (
                                    <Badge variant="neutral">
                                        {t('common.you')}
                                    </Badge>
                                )}
                            </span>
                            <span className="block truncate text-xs text-muted-foreground md:hidden">
                                <span dir="ltr">{row.original.email}</span>
                            </span>
                            {/* On phones the status column is hidden; flag the exceptions here. */}
                            {(row.original.deleted_at ||
                                !row.original.is_active) && (
                                <div className="mt-1 sm:hidden">
                                    <UserStatusBadge user={row.original} />
                                </div>
                            )}
                        </div>
                    ),
                }),
                column.accessor('email', {
                    header: t('fields.email'),
                    cell: ({ getValue }) => (
                        <span dir="ltr" className="text-muted-foreground">
                            {getValue()}
                        </span>
                    ),
                    meta: { hideBelow: 'md' },
                }),
                column.display({
                    id: 'role',
                    header: t('fields.role'),
                    cell: ({ row }) => <RoleBadge role={row.original.role} />,
                }),
                column.display({
                    id: 'status',
                    header: t('fields.status'),
                    cell: ({ row }) => <UserStatusBadge user={row.original} />,
                    meta: { hideBelow: 'sm' },
                }),
                column.display({
                    id: 'two_factor',
                    header: t('fields.two_factor'),
                    cell: ({ row }) =>
                        row.original.two_factor_enabled ? (
                            <span className="inline-flex items-center gap-1.5 text-success">
                                <ShieldCheck
                                    aria-hidden="true"
                                    className="size-4"
                                />
                                {t('two_factor.manage.enabled')}
                            </span>
                        ) : (
                            <span className="text-muted-foreground">
                                {t('two_factor.manage.disabled')}
                            </span>
                        ),
                    meta: { hideBelow: 'lg' },
                }),
                column.accessor('last_login_at', {
                    id: 'last_login',
                    header: t('fields.last_login'),
                    cell: ({ getValue }) => (
                        <DateDisplay
                            value={getValue()}
                            fallback={t('users.never_logged_in')}
                            className="text-muted-foreground"
                        />
                    ),
                    meta: { hideBelow: 'lg' },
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
                    meta: { hideBelow: 'lg' },
                }),
                // Switched on from the "Columns" menu, so shown at any width.
                ...(showPasswordChanged
                    ? [
                          column.accessor('password_changed_at', {
                              id: 'password_changed',
                              header: t('fields.password_changed'),
                              cell: ({ row }) => (
                                  <span className="text-muted-foreground">
                                      <PasswordChanged user={row.original} />
                                  </span>
                              ),
                          }),
                      ]
                    : []),
                ...(hasRowActions
                    ? [
                          column.display({
                              id: 'actions',
                              header: () => (
                                  <span className="sr-only">
                                      {t('common.actions')}
                                  </span>
                              ),
                              cell: ({ row }) =>
                                  row.original.can_impersonate && (
                                      <DropdownMenu modal={false}>
                                          <DropdownMenuTrigger asChild>
                                              <Button
                                                  variant="ghost"
                                                  size="icon-sm"
                                                  data-test="user-actions"
                                              >
                                                  <MoreHorizontal aria-hidden="true" />
                                                  <span className="sr-only">
                                                      {t('common.actions_for', {
                                                          name: row.original
                                                              .name,
                                                      })}
                                                  </span>
                                              </Button>
                                          </DropdownMenuTrigger>
                                          <DropdownMenuContent
                                              align="end"
                                              className="min-w-48"
                                          >
                                              <DropdownMenuItem
                                                  onSelect={() =>
                                                      setImpersonating(
                                                          row.original,
                                                      )
                                                  }
                                              >
                                                  <UserRoundCheck aria-hidden="true" />
                                                  {t(
                                                      'impersonation.log_in_as',
                                                      {
                                                          name: row.original
                                                              .name,
                                                      },
                                                  )}
                                              </DropdownMenuItem>
                                          </DropdownMenuContent>
                                      </DropdownMenu>
                                  ),
                              meta: { align: 'end' },
                          }),
                      ]
                    : []),
            ]),
        [t, showPasswordChanged, hasRowActions],
    );

    const filters: ServerTableFilter[] = [
        {
            key: 'role',
            label: t('fields.role'),
            allLabel: t('users.all_roles'),
            options: ROLES.map((role) => ({
                value: role,
                label: t(`roles.${role}`),
            })),
        },
        {
            key: 'status',
            label: t('fields.status'),
            allLabel: t('table.all_statuses'),
            options: [
                { value: 'active', label: t('status.active') },
                { value: 'inactive', label: t('status.inactive') },
                ...(can('users.delete')
                    ? [{ value: 'archived', label: t('status.archived') }]
                    : []),
            ],
        },
    ];

    return (
        <>
            <Head title={t('users.title')} />

            <PageContainer>
                <PageHeader
                    title={t('modules.users.title')}
                    description={t('users.description')}
                    actions={
                        can('users.create') && (
                            <Button onClick={() => setCreating(true)}>
                                <UserPlus aria-hidden="true" />
                                {t('users.new')}
                            </Button>
                        )
                    }
                />

                <UsersNav />

                <ServerDataTable
                    columns={columns}
                    rows={users}
                    state={table}
                    url={index.url()}
                    only={['users', 'table']}
                    label={t('users.title')}
                    searchPlaceholder={t('users.search_placeholder')}
                    filters={filters}
                    columnOptions={[
                        {
                            key: 'password_changed',
                            label: t('fields.password_changed'),
                        },
                    ]}
                    rowHref={(user) => show.url(user.id)}
                    getRowId={(user) => String(user.id)}
                />
            </PageContainer>

            <UserSheet
                open={creating}
                onOpenChange={setCreating}
                passwordRules={passwordRules}
            />
            <ImpersonateDialog
                user={impersonating}
                onClose={() => setImpersonating(null)}
            />
        </>
    );
}
