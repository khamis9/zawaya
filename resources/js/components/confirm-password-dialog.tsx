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
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Spinner } from '@/components/ui/spinner';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { HttpError, postJson } from '@/lib/http';
import { store } from '@/routes/password/confirm';

const schema = z.object({ password: z.string().min(1) });

/**
 * Confirm the signed-in person's password (Fortify's endpoint) over the form
 * they were filling in. Used through `usePasswordConfirmation()`.
 */
export function ConfirmPasswordDialog({
    open,
    onClose,
    onConfirmed,
}: {
    open: boolean;
    onClose: () => void;
    onConfirmed: () => void;
}) {
    const { t } = useTranslation();

    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent data-test="confirm-password-dialog">
                <DialogHeader>
                    <DialogTitle>{t('confirm_password.title')}</DialogTitle>
                    <DialogDescription>
                        {t('confirm_password.description')}
                    </DialogDescription>
                </DialogHeader>
                {open && (
                    <ConfirmPasswordForm
                        onCancel={onClose}
                        onConfirmed={onConfirmed}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

function ConfirmPasswordForm({
    onCancel,
    onConfirmed,
}: {
    onCancel: () => void;
    onConfirmed: () => void;
}) {
    const { t } = useTranslation();
    const id = useId();
    const [submitting, setSubmitting] = useState(false);
    const form = useZodForm({ schema, defaultValues: { password: '' } });

    const submit = form.handleSubmit(async (data) => {
        setSubmitting(true);

        try {
            await postJson(store.url(), data);
            onConfirmed();
        } catch (error) {
            const tooMany = error instanceof HttpError && error.status === 429;

            form.setError('password', {
                type: 'server',
                message: tooMany
                    ? t('confirm_password.too_many')
                    : (error instanceof HttpError && error.validationMessage) ||
                      t('common.something_went_wrong'),
            });
        } finally {
            setSubmitting(false);
        }
    });

    return (
        <>
            <form
                id={`${id}-form`}
                // The dialog sits inside another form's React tree: keep this
                // submit from bubbling to it.
                onSubmit={(event) => {
                    event.stopPropagation();
                    void submit(event);
                }}
                noValidate
            >
                <Controller
                    control={form.control}
                    name="password"
                    render={({ field, fieldState }) => (
                        <Field data-invalid={fieldState.invalid}>
                            <FieldLabel htmlFor={id}>
                                {t('fields.password')}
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
                            />
                            <FieldError errors={[fieldState.error]} />
                        </Field>
                    )}
                />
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
                    {t('confirm_password.submit')}
                </Button>
            </DialogFooter>
        </>
    );
}
