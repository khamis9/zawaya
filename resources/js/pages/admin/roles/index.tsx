import { Head, router } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { Fragment, useEffect, useMemo, useState } from 'react';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Spinner } from '@/components/ui/spinner';
import { UsersNav } from '@/components/users/users-nav';
import { useTranslation } from '@/hooks/use-translation';
import { formatNumber } from '@/lib/format';
import {
    actionLabelKey,
    groupPermissions,
    moduleTitleKey,
} from '@/lib/permission-labels';
import type { Permission, RoleName } from '@/lib/permissions';
import { cn } from '@/lib/utils';
import { update } from '@/routes/admin/roles';
import type { RoleSummary } from '@/types';

type RolesIndexProps = {
    roles: RoleSummary[];
    permissions: Permission[];
    /** Only an administrator edits the matrix; others who may view users read it. */
    editable: boolean;
    /** Permissions that show money: the factory role can never hold them. */
    factory_forbidden: Permission[];
};

type Draft = Record<RoleName, Set<Permission>>;

function draftFrom(roles: RoleSummary[]): Draft {
    return Object.fromEntries(
        roles.map((role) => [role.name, new Set(role.permissions)]),
    ) as Draft;
}

function sameSet(a: Set<Permission>, b: readonly Permission[]): boolean {
    return a.size === b.length && b.every((permission) => a.has(permission));
}

export default function RolesIndex({
    roles,
    permissions,
    editable,
    factory_forbidden: factoryForbidden,
}: RolesIndexProps) {
    const { t } = useTranslation();
    const [draft, setDraft] = useState<Draft>(() => draftFrom(roles));
    const [saving, setSaving] = useState(false);
    const groups = useMemo(() => groupPermissions(permissions), [permissions]);

    // Fresh server state (after saving, or another admin's change) replaces the draft.
    useEffect(() => {
        if (!saving) {
            setDraft(draftFrom(roles));
        }
    }, [roles, saving]);

    const dirty = roles.filter(
        (role) => !role.locked && !sameSet(draft[role.name], role.permissions),
    );

    // The factory column can't take permissions that show money.
    const forbidden = (role: RoleName, permission: Permission): boolean =>
        role === 'factory' && factoryForbidden.includes(permission);

    const toggle = (
        role: RoleName,
        list: Permission[],
        checked: boolean,
    ): void =>
        setDraft((current) => {
            const next = new Set(current[role]);
            list.filter((permission) => !forbidden(role, permission)).forEach(
                (permission) =>
                    checked ? next.add(permission) : next.delete(permission),
            );

            return { ...current, [role]: next };
        });

    const save = async (): Promise<void> => {
        setSaving(true);

        for (const role of dirty) {
            if (role.id === null) {
                continue;
            }

            await new Promise<void>((resolve) =>
                router.put(
                    update.url(role.id as number),
                    {
                        permissions: permissions.filter((permission) =>
                            draft[role.name].has(permission),
                        ),
                    },
                    {
                        preserveScroll: true,
                        preserveState: true,
                        onFinish: () => resolve(),
                    },
                ),
            );
        }

        setSaving(false);
    };

    return (
        <>
            <Head title={t('roles.title')} />

            <PageContainer className="pb-28">
                <PageHeader
                    title={t('modules.users.title')}
                    description={t('roles.description')}
                />

                <UsersNav />

                <div className="overflow-hidden rounded-xl border bg-card shadow-soft">
                    <div className="overflow-x-auto overscroll-x-contain">
                        <table
                            className="w-full min-w-[34rem] text-sm"
                            aria-label={t('roles.title')}
                        >
                            <thead className="bg-muted/60">
                                <tr className="border-b">
                                    <th
                                        scope="col"
                                        className="sticky start-0 z-10 bg-muted px-4 py-3 text-start text-xs font-semibold text-muted-foreground"
                                    >
                                        {t('roles.permission_column')}
                                    </th>
                                    {roles.map((role) => (
                                        <th
                                            key={role.name}
                                            scope="col"
                                            className="w-28 px-3 py-3 text-center align-bottom"
                                        >
                                            <span className="flex flex-col items-center gap-0.5">
                                                <span className="inline-flex items-center gap-1 text-sm font-semibold text-foreground">
                                                    {role.locked && (
                                                        <Lock
                                                            aria-hidden="true"
                                                            className="size-3.5 text-caramel-ink"
                                                        />
                                                    )}
                                                    {t(`roles.${role.name}`)}
                                                </span>
                                                <span className="text-xs font-normal text-muted-foreground tabular">
                                                    {t('roles.users_count', {
                                                        count: formatNumber(
                                                            role.users_count,
                                                        ),
                                                    })}
                                                </span>
                                            </span>
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {groups.map((group) => {
                                    const moduleTitle = t(
                                        moduleTitleKey(group.module),
                                    );

                                    return (
                                        <Fragment key={group.module}>
                                            <tr className="border-b bg-muted/30">
                                                <th
                                                    scope="rowgroup"
                                                    className="sticky start-0 z-10 bg-[color-mix(in_oklab,var(--card),var(--muted)_40%)] px-4 py-2.5 text-start font-semibold text-foreground"
                                                >
                                                    {moduleTitle}
                                                </th>
                                                {roles.map((role) => {
                                                    const granted =
                                                        group.permissions.filter(
                                                            (permission) =>
                                                                draft[
                                                                    role.name
                                                                ].has(
                                                                    permission,
                                                                ),
                                                        ).length;
                                                    const state =
                                                        granted === 0
                                                            ? false
                                                            : granted ===
                                                                group
                                                                    .permissions
                                                                    .length
                                                              ? true
                                                              : 'indeterminate';

                                                    return (
                                                        <td
                                                            key={role.name}
                                                            className="px-3 py-2.5 text-center"
                                                        >
                                                            <Checkbox
                                                                checked={state}
                                                                disabled={
                                                                    role.locked ||
                                                                    !editable ||
                                                                    saving ||
                                                                    group.permissions.every(
                                                                        (
                                                                            permission,
                                                                        ) =>
                                                                            forbidden(
                                                                                role.name,
                                                                                permission,
                                                                            ),
                                                                    )
                                                                }
                                                                onCheckedChange={(
                                                                    checked,
                                                                ) =>
                                                                    toggle(
                                                                        role.name,
                                                                        group.permissions,
                                                                        checked ===
                                                                            true,
                                                                    )
                                                                }
                                                                aria-label={t(
                                                                    'roles.select_module',
                                                                    {
                                                                        module: moduleTitle,
                                                                        role: t(
                                                                            `roles.${role.name}`,
                                                                        ),
                                                                    },
                                                                )}
                                                            />
                                                        </td>
                                                    );
                                                })}
                                            </tr>
                                            {group.permissions.map(
                                                (permission) => {
                                                    const label = t(
                                                        actionLabelKey(
                                                            permission,
                                                        ),
                                                    );

                                                    return (
                                                        <tr
                                                            key={permission}
                                                            className="border-b last:border-0 hover:bg-accent/30"
                                                        >
                                                            <th
                                                                scope="row"
                                                                className="sticky start-0 z-10 bg-card py-2 ps-8 pe-4 text-start font-normal text-muted-foreground"
                                                            >
                                                                {label}
                                                            </th>
                                                            {roles.map(
                                                                (role) => (
                                                                    <td
                                                                        key={
                                                                            role.name
                                                                        }
                                                                        className="px-3 py-2 text-center"
                                                                    >
                                                                        <Checkbox
                                                                            checked={draft[
                                                                                role
                                                                                    .name
                                                                            ].has(
                                                                                permission,
                                                                            )}
                                                                            disabled={
                                                                                role.locked ||
                                                                                !editable ||
                                                                                saving ||
                                                                                forbidden(
                                                                                    role.name,
                                                                                    permission,
                                                                                )
                                                                            }
                                                                            onCheckedChange={(
                                                                                checked,
                                                                            ) =>
                                                                                toggle(
                                                                                    role.name,
                                                                                    [
                                                                                        permission,
                                                                                    ],
                                                                                    checked ===
                                                                                        true,
                                                                                )
                                                                            }
                                                                            aria-label={t(
                                                                                'roles.permission_for',
                                                                                {
                                                                                    permission: `${moduleTitle} · ${label}`,
                                                                                    role: t(
                                                                                        `roles.${role.name}`,
                                                                                    ),
                                                                                },
                                                                            )}
                                                                        />
                                                                    </td>
                                                                ),
                                                            )}
                                                        </tr>
                                                    );
                                                },
                                            )}
                                        </Fragment>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                </div>

                <p className="inline-flex items-center gap-2 text-sm text-muted-foreground">
                    <Lock
                        aria-hidden="true"
                        className="size-3.5 text-caramel-ink"
                    />
                    {t(editable ? 'roles.admin_locked' : 'roles.admin_only')}
                </p>
            </PageContainer>

            {/* Save bar: appears once something changed. */}
            <div
                className={cn(
                    'sticky bottom-0 z-20 border-t bg-background/90 backdrop-blur-sm transition-[opacity,visibility] duration-200 ease-out motion-reduce:transition-none',
                    dirty.length > 0 || saving
                        ? 'visible opacity-100'
                        : 'pointer-events-none invisible opacity-0',
                )}
                inert={dirty.length === 0 && !saving}
            >
                <div className="mx-auto flex w-full max-w-6xl flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center sm:px-6 lg:px-10">
                    <p
                        className="me-auto text-sm text-foreground"
                        role="status"
                    >
                        {dirty.length > 0 &&
                            t('roles.unsaved', {
                                roles: dirty
                                    .map((role) => t(`roles.${role.name}`))
                                    .join(' · '),
                            })}
                    </p>
                    <div className="flex gap-2">
                        <Button
                            variant="outline"
                            disabled={saving}
                            onClick={() => setDraft(draftFrom(roles))}
                            className="flex-1 sm:flex-none"
                        >
                            {t('common.discard_changes')}
                        </Button>
                        <Button
                            disabled={saving}
                            onClick={() => void save()}
                            className="flex-1 sm:flex-none"
                        >
                            {saving && <Spinner />}
                            {t('common.save_changes')}
                        </Button>
                    </div>
                </div>
            </div>
        </>
    );
}
