import { router } from '@inertiajs/react';
import { useId, useState } from 'react';
import { Controller } from 'react-hook-form';
import * as z from 'zod';
import { RequiredMark } from '@/components/form/form-fields';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Spinner } from '@/components/ui/spinner';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { impersonate } from '@/routes/admin/users';
import type { ManagedUser } from '@/types';

const schema = z.object({ password: z.string().min(1) });

/**
 * "Log in as" an employee, confirmed with the administrator's own password.
 * Shown while `user` is set.
 */
export function ImpersonateDialog({
    user,
    onClose,
}: {
    user: ManagedUser | null;
    onClose: () => void;
}) {
    const { t } = useTranslation();

    return (
        <Dialog
            open={user !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            {user && (
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {t('impersonation.dialog_title', {
                                name: user.name,
                            })}
                        </DialogTitle>
                        <DialogDescription>
                            {t('impersonation.dialog_description', {
                                name: user.name,
                            })}
                        </DialogDescription>
                    </DialogHeader>
                    <ImpersonateForm user={user} onCancel={onClose} />
                </DialogContent>
            )}
        </Dialog>
    );
}

function ImpersonateForm({
    user,
    onCancel,
}: {
    user: ManagedUser;
    onCancel: () => void;
}) {
    const { t } = useTranslation();
    const id = useId();
    const [submitting, setSubmitting] = useState(false);
    const [refused, setRefused] = useState<string | null>(null);
    const form = useZodForm({ schema, defaultValues: { password: '' } });

    const submit = form.handleSubmit((data) => {
        setRefused(null);

        // Success answers with a full page load as the employee.
        router.post(impersonate.url(user.id), data, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setSubmitting(true),
            onFinish: () => setSubmitting(false),
            onError: (errors) => {
                setRefused(errors.user ?? null);
                form.setServerErrors(errors);
            },
        });
    });

    return (
        <>
            <form id={`${id}-form`} onSubmit={submit} noValidate>
                <Controller
                    control={form.control}
                    name="password"
                    render={({ field, fieldState }) => (
                        <Field data-invalid={fieldState.invalid}>
                            <FieldLabel htmlFor={id}>
                                {t('impersonation.your_password')}
                                <RequiredMark />
                            </FieldLabel>
                            <PasswordInput
                                {...field}
                                id={id}
                                dir="ltr"
                                autoComplete="current-password"
                                autoFocus
                                aria-required
                                aria-invalid={fieldState.invalid}
                                aria-describedby={`${id}-hint`}
                            />
                            <FieldDescription id={`${id}-hint`}>
                                {t('impersonation.your_password_hint')}
                            </FieldDescription>
                            <FieldError errors={[fieldState.error]} />
                        </Field>
                    )}
                />
                {refused && <FieldError>{refused}</FieldError>}
            </form>
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    disabled={submitting}
                    onClick={onCancel}
                >
                    {t('common.cancel')}
                </Button>
                <Button type="submit" form={`${id}-form`} disabled={submitting}>
                    {submitting && <Spinner />}
                    {t('impersonation.confirm')}
                </Button>
            </DialogFooter>
        </>
    );
}
