import { router } from '@inertiajs/react';
import { useId, useState } from 'react';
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
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { password } from '@/routes/admin/users';
import type { ManagedUser } from '@/types';

const schema = z.object({ password: z.string().min(8).max(255) });

/**
 * Set a new password for someone else; they are signed out everywhere.
 */
export function ResetPasswordDialog({
    user,
    open,
    onOpenChange,
}: {
    user: ManagedUser;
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
                {open && (
                    <ResetPasswordForm
                        user={user}
                        onDone={() => onOpenChange(false)}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

function ResetPasswordForm({
    user,
    onDone,
}: {
    user: ManagedUser;
    onDone: () => void;
}) {
    const { t } = useTranslation();
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);
    const form = useZodForm({ schema, defaultValues: { password: '' } });

    const submit = form.handleSubmit((data) =>
        router.put(password.url(user.id), data, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setSubmitting(true),
            onFinish: () => setSubmitting(false),
            onSuccess: () => onDone(),
            onError: (errors) => form.setServerErrors(errors),
        }),
    );

    return (
        <>
            <form id={formId} onSubmit={submit} noValidate>
                <PasswordField
                    control={form.control}
                    name="password"
                    label={t('fields.new_password')}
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
                <Button type="submit" form={formId} disabled={submitting}>
                    {submitting && <Spinner />}
                    {t('users.reset_password')}
                </Button>
            </DialogFooter>
        </>
    );
}
