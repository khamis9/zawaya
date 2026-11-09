import { router } from '@inertiajs/react';
import { useState } from 'react';
import { TextareaField } from '@/components/form/form-fields';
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
import * as z from 'zod';
import { status as statusRoute } from '@/routes/preforms';
import type { Preform, PreformStatus } from '@/types';

type TargetStatus = Exclude<PreformStatus, 'cancelled'>;

const schema = z.object({ note: z.string().trim().max(2000) });

/**
 * Move a preform to pending, active or archived, with an optional note.
 */
export function PreformStatusDialog({
    preform,
    target,
    onClose,
}: {
    preform: Preform;
    target: TargetStatus | null;
    onClose: () => void;
}) {
    return (
        <Dialog
            open={target !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent>
                {target && (
                    <StatusForm
                        preform={preform}
                        target={target}
                        onClose={onClose}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

function StatusForm({
    preform,
    target,
    onClose,
}: {
    preform: Preform;
    target: TargetStatus;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [submitting, setSubmitting] = useState(false);
    const form = useZodForm({ schema, defaultValues: { note: '' } });
    const action =
        target === 'active' && preform.status === 'archived'
            ? 'reopen'
            : target;

    const submit = form.handleSubmit((data) => {
        router.put(
            statusRoute.url(preform.id),
            { status: target, note: data.note || null },
            {
                preserveScroll: true,
                onStart: () => setSubmitting(true),
                onFinish: () => setSubmitting(false),
                onSuccess: onClose,
                onError: form.setServerErrors,
            },
        );
    });

    return (
        <form onSubmit={submit} noValidate className="grid gap-4">
            <DialogHeader>
                <DialogTitle>
                    {t(`preforms.status_actions.${action}`)}
                </DialogTitle>
                <DialogDescription>
                    {t(`preforms.status_hints.${action}`)}
                </DialogDescription>
            </DialogHeader>
            <TextareaField
                control={form.control}
                name="note"
                label={`${t('fields.notes')} (${t('common.optional')})`}
                dir="auto"
                rows={3}
            />
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    disabled={submitting}
                    onClick={onClose}
                >
                    {t('common.cancel')}
                </Button>
                <Button type="submit" disabled={submitting}>
                    {submitting && <Spinner />}
                    {t('common.confirm')}
                </Button>
            </DialogFooter>
        </form>
    );
}
