import { Head, Link } from '@inertiajs/react';
import {
    Check,
    KeyRound,
    Pencil,
    ShieldCheck,
    UserRound,
    UserRoundCheck,
} from 'lucide-react';
import { useState } from 'react';
import { ActivityTimeline } from '@/components/activity-timeline';
import { ArchivedNotice } from '@/components/archived-notice';
import { DateDisplay } from '@/components/date-display';
import { InfoCard, InfoItem } from '@/components/info-card';
import { nativeLanguageNames } from '@/components/language-toggle';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PhoneLink } from '@/components/phone-link';
import { RecordActions } from '@/components/record-actions';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { ImpersonateDialog } from '@/components/users/impersonate-dialog';
import { ResetPasswordDialog } from '@/components/users/reset-password-dialog';
import { PasswordChanged } from '@/components/users/password-changed';
import { RoleBadge, UserStatusBadge } from '@/components/users/user-badges';
import { UserSheet } from '@/components/users/user-sheet';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import {
    actionLabelKey,
    groupPermissions,
    moduleTitleKey,
} from '@/lib/permission-labels';
import type { Permission } from '@/lib/permissions';
import { edit as editProfile } from '@/routes/profile';
import { index as rolesIndex } from '@/routes/admin/roles';
import { destroy, forceDelete, index, restore } from '@/routes/admin/users';
import type { ActivityEntry, ManagedUser, PasswordRules } from '@/types';

type UserShowProps = {
    user: ManagedUser;
    permissions: Permission[];
    password_rules: PasswordRules;
    /** An administrator may delete this archived account for good. */
    can_purge: boolean;
    activity?: ActivityEntry[];
};

export default function UserShow({
    user,
    permissions,
    password_rules: passwordRules,
    can_purge: canPurge,
    activity,
}: UserShowProps) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const [editing, setEditing] = useState(false);
    const [resetting, setResetting] = useState(false);
    const [impersonating, setImpersonating] = useState(false);
    const archived = user.deleted_at !== null;
    const isAdmin = user.role === 'admin';
    const canUpdate = can('users.update') && user.can_manage;
    const canDelete = can('users.delete') && user.can_manage;

    return (
        <>
            <Head title={user.name} />

            <PageContainer>
                <PageHeader
                    breadcrumbs={[
                        { title: t('modules.users.title'), href: index() },
                        { title: user.name, href: '' },
                    ]}
                    title={user.name}
                    description={<span dir="ltr">{user.email}</span>}
                    meta={
                        <>
                            <RoleBadge role={user.role} />
                            <UserStatusBadge user={user} />
                            {user.is_current && (
                                <Badge variant="neutral">
                                    {t('common.you')}
                                </Badge>
                            )}
                        </>
                    }
                    actions={
                        <>
                            {user.can_impersonate && (
                                <Button
                                    variant="outline"
                                    onClick={() => setImpersonating(true)}
                                    data-test="impersonate"
                                >
                                    <UserRoundCheck aria-hidden="true" />
                                    {t('impersonation.log_in_as', {
                                        name: user.name,
                                    })}
                                </Button>
                            )}
                            {!archived && canUpdate && (
                                <Button
                                    variant="outline"
                                    onClick={() => setEditing(true)}
                                >
                                    <Pencil aria-hidden="true" />
                                    {t('common.edit')}
                                </Button>
                            )}
                            <RecordActions
                                name={user.name}
                                archived={archived}
                                archive={
                                    canDelete && !user.is_current
                                        ? destroy(user.id)
                                        : undefined
                                }
                                archiveDescription={t(
                                    'users.archive_description',
                                )}
                                restore={
                                    canDelete ? restore(user.id) : undefined
                                }
                                purge={
                                    canPurge ? forceDelete(user.id) : undefined
                                }
                                purgeDescription={t('users.delete_description')}
                            >
                                {!archived && !user.is_current && canUpdate && (
                                    <DropdownMenuItem
                                        onSelect={() => setResetting(true)}
                                    >
                                        <KeyRound aria-hidden="true" />
                                        {t('users.reset_password')}
                                    </DropdownMenuItem>
                                )}
                            </RecordActions>
                        </>
                    }
                />

                {archived && <ArchivedNotice />}

                {user.is_current && (
                    <p className="rounded-xl border bg-card px-4 py-3 text-sm text-muted-foreground">
                        {t('users.self_notice')}{' '}
                        <Link
                            href={editProfile()}
                            className="touch-hitbox font-medium text-caramel-ink underline-offset-4 hover:underline"
                        >
                            {t('nav.account_settings')}
                        </Link>
                    </p>
                )}

                <div className="grid gap-6 lg:grid-cols-5">
                    <InfoCard
                        title={t('users.account_title')}
                        icon={UserRound}
                        columns={1}
                        className="lg:col-span-2"
                    >
                        <InfoItem label={t('fields.email')}>
                            <a
                                href={`mailto:${user.email}`}
                                dir="ltr"
                                className="touch-hitbox underline-offset-4 hover:underline"
                            >
                                {user.email}
                            </a>
                        </InfoItem>
                        <InfoItem label={t('fields.phone')}>
                            {user.phone && (
                                <PhoneLink phone={user.phone} actions />
                            )}
                        </InfoItem>
                        <InfoItem label={t('fields.locale')}>
                            {nativeLanguageNames[user.locale]}
                        </InfoItem>
                        <InfoItem label={t('fields.two_factor')}>
                            {user.two_factor_enabled
                                ? t('two_factor.manage.enabled')
                                : t('two_factor.manage.disabled')}
                        </InfoItem>
                        <InfoItem label={t('fields.last_login')}>
                            <DateDisplay
                                value={user.last_login_at}
                                withTime
                                fallback={t('users.never_logged_in')}
                            />
                        </InfoItem>
                        <InfoItem label={t('fields.password_changed')}>
                            <PasswordChanged user={user} withTime />
                        </InfoItem>
                        <InfoItem label={t('fields.created_at')}>
                            <DateDisplay value={user.created_at} />
                        </InfoItem>
                    </InfoCard>

                    <section className="rounded-xl border bg-card p-5 shadow-soft sm:p-6 lg:col-span-3">
                        <div className="mb-4 flex items-start gap-3">
                            <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-caramel-soft">
                                <ShieldCheck
                                    aria-hidden="true"
                                    className="size-4 text-caramel-ink"
                                />
                            </span>
                            <div className="me-auto space-y-1">
                                <h2 className="text-sm font-semibold text-foreground">
                                    {t('users.access_title')}
                                </h2>
                                {user.role && (
                                    <p className="text-sm text-muted-foreground">
                                        {isAdmin
                                            ? t('users.admin_all_access')
                                            : t('users.access_description', {
                                                  role: t(`roles.${user.role}`),
                                              })}
                                    </p>
                                )}
                            </div>
                            {can('users.view') && (
                                <Button asChild variant="link" size="sm">
                                    <Link href={rolesIndex()}>
                                        {t('users.tabs.roles')}
                                    </Link>
                                </Button>
                            )}
                        </div>
                        {!isAdmin && (
                            <dl className="divide-y">
                                {groupPermissions(permissions).map((group) => (
                                    <div
                                        key={group.module}
                                        className="flex flex-col gap-1.5 py-2.5 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:gap-4"
                                    >
                                        <dt className="text-sm text-foreground sm:w-44 sm:shrink-0">
                                            {t(moduleTitleKey(group.module))}
                                        </dt>
                                        <dd className="flex flex-wrap gap-1.5">
                                            {group.permissions.map(
                                                (permission) => (
                                                    <Badge
                                                        key={permission}
                                                        variant="success"
                                                        className="font-normal"
                                                    >
                                                        <Check aria-hidden="true" />
                                                        {t(
                                                            actionLabelKey(
                                                                permission,
                                                            ),
                                                        )}
                                                    </Badge>
                                                ),
                                            )}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        )}
                    </section>
                </div>

                <ActivityTimeline
                    entries={activity}
                    description={t('activity.description_user')}
                    record={{ type: 'user', id: user.id }}
                />
            </PageContainer>

            {canUpdate && (
                <>
                    <UserSheet
                        open={editing}
                        onOpenChange={setEditing}
                        passwordRules={passwordRules}
                        user={user}
                    />
                    <ResetPasswordDialog
                        user={user}
                        passwordRules={passwordRules}
                        open={resetting}
                        onOpenChange={setResetting}
                    />
                </>
            )}

            <ImpersonateDialog
                user={impersonating ? user : null}
                onClose={() => setImpersonating(false)}
            />
        </>
    );
}
