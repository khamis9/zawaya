import { router } from '@inertiajs/react';
import { Info } from 'lucide-react';
import { useId, useMemo, useState } from 'react';
import * as z from 'zod';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { PasswordField } from '@/components/users/password-field';
import { usePasswordConfirmation } from '@/hooks/use-password-confirmation';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { describePasswordRules, passwordString } from '@/lib/passwords';
import { password } from '@/routes/admin/users';
import type { ManagedUser, PasswordRules } from '@/types';

/**
 * Set a new password for someone else, typed or generated; they are signed out
 * everywhere.
 */
export function ResetPasswordDialog({
    user,
    passwordRules,
    open,
    onOpenChange,
}: {
    user: ManagedUser;
    passwordRules: PasswordRules;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const { t } = useTranslation();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {t('users.reset_password_title', { name: user.name })}
                    </DialogTitle>
                    <DialogDescription>
                        {t('users.reset_password_description')}
                    </DialogDescription>
                </DialogHeader>
                <p className="flex items-start gap-2.5 rounded-lg bg-muted px-4 py-3 text-sm text-muted-foreground">
                    <Info
                        aria-hidden="true"
                        className="mt-0.5 size-4 shrink-0"
                    />
                    {t('users.password_unreadable_note')}
                </p>
                {open && (
                    <ResetPasswordForm
                        user={user}
                        passwordRules={passwordRules}
                        onDone={() => onOpenChange(false)}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

function ResetPasswordForm({
    user,
    passwordRules,
    onDone,
}: {
    user: ManagedUser;
    passwordRules: PasswordRules;
    onDone: () => void;
}) {
    const { t, locale } = useTranslation();
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);
    const schema = useMemo(
        () =>
            z.object({
                password: passwordString(
                    passwordRules,
                    t('users.password_unmet', {
                        list: describePasswordRules(passwordRules, t, locale),
                    }),
                ),
            }),
        [passwordRules, t, locale],
    );
    const form = useZodForm({ schema, defaultValues: { password: '' } });

    const { confirmThen, checking, passwordDialog } = usePasswordConfirmation();

    // Resetting a password asks for the administrator's own first.
    const submit = form.handleSubmit((data) =>
        confirmThen(() =>
            router.put(password.url(user.id), data, {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSubmitting(true),
                onFinish: () => setSubmitting(false),
                onSuccess: () => onDone(),
                onError: (errors) => form.setServerErrors(errors),
            }),
        ),
    );

    return (
        <>
            <form id={formId} onSubmit={submit} noValidate>
                <PasswordField
                    control={form.control}
                    name="password"
                    label={t('fields.new_password')}
                    rules={passwordRules}
                    description={t('users.password_hint')}
                />
            </form>
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    disabled={submitting}
                    onClick={onDone}
                >
                    {t('common.cancel')}
                </Button>
                <Button
                    type="submit"
                    form={formId}
                    disabled={submitting || checking}
                >
                    {(submitting || checking) && <Spinner />}
                    {t('users.reset_password')}
                </Button>
            </DialogFooter>
            {passwordDialog}
        </>
    );
}
