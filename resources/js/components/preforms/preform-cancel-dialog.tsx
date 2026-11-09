import { router } from '@inertiajs/react';
import { useState } from 'react';
import * as z from 'zod';
import { TextareaField } from '@/components/form/form-fields';
import { Money } from '@/components/money';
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
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { toCents } from '@/lib/preforms';
import { store } from '@/routes/preforms/cancellation';
import type { Preform } from '@/types';

/**
 * Cancel a preform. A reason is required.
 */
export function PreformCancelDialog({
    preform,
    open,
    onClose,
}: {
    preform: Preform;
    open: boolean;
    onClose: () => void;
}) {
    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent>
                {open && <CancelForm preform={preform} onClose={onClose} />}
            </DialogContent>
        </Dialog>
    );
}

function CancelForm({
    preform,
    onClose,
}: {
    preform: Preform;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [submitting, setSubmitting] = useState(false);
    const form = useZodForm({
        schema: z.object({ reason: z.string().trim().min(1).max(2000) }),
        defaultValues: { reason: '' },
    });

    const submit = form.handleSubmit((data) => {
        router.post(store.url(preform.id), data, {
            preserveScroll: true,
            onStart: () => setSubmitting(true),
            onFinish: () => setSubmitting(false),
            onSuccess: onClose,
            onError: form.setServerErrors,
        });
    });

    return (
        <form onSubmit={submit} noValidate className="grid gap-4">
            <DialogHeader>
                <DialogTitle>
                    {t('preforms.cancellation.title', {
                        number: preform.number,
                    })}
                </DialogTitle>
                <DialogDescription>
                    {t('preforms.cancellation.description')}
                </DialogDescription>
            </DialogHeader>
            {toCents(preform.paid) > 0 && (
                <p className="rounded-lg bg-warning-soft px-3 py-2 text-sm text-warning">
                    {t('preforms.cancellation.paid_warning')}{' '}
                    <Money amount={preform.paid} className="font-semibold" />
                </p>
            )}
            <TextareaField
                control={form.control}
                name="reason"
                label={t('preforms.cancellation.reason')}
                dir="auto"
                rows={3}
                required
            />
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    disabled={submitting}
                    onClick={onClose}
                >
                    {t('common.back')}
                </Button>
                <Button
                    type="submit"
                    variant="destructive"
                    disabled={submitting}
                >
                    {submitting && <Spinner />}
                    {t('preforms.cancellation.confirm')}
                </Button>
            </DialogFooter>
        </form>
    );
}
