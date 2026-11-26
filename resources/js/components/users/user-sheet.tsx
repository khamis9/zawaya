import { router } from '@inertiajs/react';
import { useId, useMemo, useState } from 'react';
import * as z from 'zod';
import {
    SelectField,
    SwitchField,
    TextField,
} from '@/components/form/form-fields';
import { nativeLanguageNames } from '@/components/language-toggle';
import { ResourceSheet, ResourceSheetForm } from '@/components/resource-sheet';
import { PasswordField } from '@/components/users/password-field';
import { RoleBadge } from '@/components/users/user-badges';
import { useAuth } from '@/hooks/use-auth';
import { usePasswordConfirmation } from '@/hooks/use-password-confirmation';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { describePasswordRules, passwordString } from '@/lib/passwords';
import { ROLES } from '@/lib/permissions';
import { store, update } from '@/routes/admin/users';
import type { ManagedUser, PasswordRules } from '@/types';

const schema = z.object({
    name: z.string().trim().min(1).max(255),
    email: z.email().max(255),
    phone: z.string().trim().max(30),
    role: z.enum(ROLES),
    locale: z.enum(['en', 'ar']),
    is_active: z.boolean(),
    password: z.string(),
});

export type UserSheetProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    passwordRules: PasswordRules;
    /** Edit this user; omit to create one. */
    user?: ManagedUser | null;
};

/**
 * Create a staff account (with the password the admin sets) or edit one.
 */
export function UserSheet({
    open,
    onOpenChange,
    passwordRules,
    user,
}: UserSheetProps) {
    return (
        <ResourceSheet open={open} onOpenChange={onOpenChange}>
            <UserForm
                user={user}
                passwordRules={passwordRules}
                onClose={() => onOpenChange(false)}
            />
        </ResourceSheet>
    );
}

function UserForm({
    user,
    passwordRules,
    onClose,
}: {
    user?: ManagedUser | null;
    passwordRules: PasswordRules;
    onClose: () => void;
}) {
    const { t, locale } = useTranslation();
    const { hasRole } = useAuth();
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);
    const isSelf = user?.is_current ?? false;
    // Only an administrator gives someone the administrator role.
    const roles = ROLES.filter((role) => role !== 'admin' || hasRole('admin'));

    const formSchema = useMemo(
        () =>
            user
                ? schema
                : schema.extend({
                      password: passwordString(
                          passwordRules,
                          t('users.password_unmet', {
                              list: describePasswordRules(
                                  passwordRules,
                                  t,
                                  locale,
                              ),
                          }),
                      ),
                  }),
        [user, passwordRules, t, locale],
    );

    const form = useZodForm({
        schema: formSchema,
        defaultValues: {
            name: user?.name ?? '',
            email: user?.email ?? '',
            phone: user?.phone?.display ?? '',
            role: user?.role ?? 'sales',
            locale: user?.locale ?? 'ar',
            is_active: user?.is_active ?? true,
            password: '',
        },
    });

    const { confirmThen, checking, passwordDialog } = usePasswordConfirmation();

    const submit = form.handleSubmit((data) => {
        const payload = {
            name: data.name,
            email: data.email,
            phone: data.phone || null,
            role: data.role,
            locale: data.locale,
            is_active: data.is_active,
            ...(user ? {} : { password: data.password }),
        };

        const options = {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setSubmitting(true),
            onFinish: () => setSubmitting(false),
            onSuccess: () => onClose(),
            onError: (errors: Record<string, string>) =>
                form.setServerErrors(errors),
        };

        if (!user) {
            router.post(store.url(), payload, options);
        } else if (data.role !== user.role) {
            // Changing a role asks for the password first.
            confirmThen(() =>
                router.put(update.url(user.id), payload, options),
            );
        } else {
            router.put(update.url(user.id), payload, options);
        }
    });

    return (
        <>
            <ResourceSheetForm
                title={
                    user
                        ? t('common.edit_named', { name: user.name })
                        : t('users.new')
                }
                description={
                    user
                        ? t('users.edit_description')
                        : t('users.create_description')
                }
                formId={formId}
                submitting={submitting || checking}
                onCancel={onClose}
            >
                <form
                    id={formId}
                    onSubmit={submit}
                    noValidate
                    className="grid gap-5 sm:grid-cols-2"
                >
                    <TextField
                        control={form.control}
                        name="name"
                        label={t('fields.name')}
                        required
                        autoComplete="off"
                        className="sm:col-span-2"
                    />
                    <TextField
                        control={form.control}
                        name="email"
                        label={t('fields.email')}
                        required
                        type="email"
                        dir="ltr"
                        autoComplete="off"
                        placeholder={t('fields.email_placeholder')}
                        className="sm:col-span-2"
                    />
                    <TextField
                        control={form.control}
                        name="phone"
                        label={t('fields.phone')}
                        type="tel"
                        dir="ltr"
                        inputMode="tel"
                        autoComplete="off"
                        placeholder={t('fields.phone_placeholder')}
                        className="sm:col-span-2"
                    />
                    {isSelf ? (
                        <div className="space-y-2">
                            <p className="text-sm font-medium">
                                {t('fields.role')}
                            </p>
                            <RoleBadge role={user?.role ?? null} />
                        </div>
                    ) : (
                        <SelectField
                            control={form.control}
                            name="role"
                            label={t('fields.role')}
                            required
                            options={roles.map((role) => ({
                                value: role,
                                label: t(`roles.${role}`),
                            }))}
                        />
                    )}
                    <SelectField
                        control={form.control}
                        name="locale"
                        label={t('fields.locale')}
                        required
                        description={t('users.locale_hint')}
                        options={(['ar', 'en'] as const).map((locale) => ({
                            value: locale,
                            label: nativeLanguageNames[locale],
                        }))}
                    />
                    {!user && (
                        <div className="sm:col-span-2">
                            <PasswordField
                                control={form.control}
                                name="password"
                                label={t('fields.password')}
                                rules={passwordRules}
                                description={t('users.password_hint')}
                            />
                        </div>
                    )}
                    {isSelf ? (
                        <p className="rounded-lg bg-muted px-4 py-3 text-sm text-muted-foreground sm:col-span-2">
                            {t('users.self_notice')}
                        </p>
                    ) : (
                        <SwitchField
                            control={form.control}
                            name="is_active"
                            label={t('fields.is_active')}
                            description={t('users.active_hint')}
                            className="sm:col-span-2"
                        />
                    )}
                </form>
            </ResourceSheetForm>
            {passwordDialog}
        </>
    );
}
