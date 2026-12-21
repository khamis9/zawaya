import { router } from '@inertiajs/react';
import { useState } from 'react';
import * as z from 'zod';
import {
    CollectedFields,
    collectedPayload,
    collectedSchema,
} from '@/components/customer-accounts/payment-fields';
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
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { toCents } from '@/lib/preforms';
import { status as statusRoute } from '@/routes/preforms';
import type { Preform, PreformStatus } from '@/types';

type TargetStatus = Exclude<PreformStatus, 'cancelled'>;

/**
 * Move a preform to pending, active or archived, with an optional note.
 * Marking it delivered can record what was collected in the same step.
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
    const { can } = useAuth();
    const [submitting, setSubmitting] = useState(false);
    const collects =
        target === 'archived' &&
        can('customer_accounts.create') &&
        toCents(preform.remaining ?? '0') > 0;
    // Without money on the preform (the factory's view) nothing is collected.
    const remaining = preform.remaining ?? '0';
    const form = useZodForm({
        schema: z.object({
            note: z.string().trim().max(2000),
            ...collectedSchema(t, { ...preform, remaining }),
        }),
        defaultValues: {
            note: '',
            collected_amount: collects ? remaining : '',
            collected_method: 'cash',
        },
    });
    const action =
        target === 'active' && preform.status === 'archived'
            ? 'reopen'
            : target;

    const submit = form.handleSubmit((data) => {
        router.put(
            statusRoute.url(preform.id),
            {
                status: target,
                note: data.note || null,
                ...(collects ? collectedPayload(data) : {}),
            },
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
            {collects && (
                <CollectedFields control={form.control} remaining={remaining} />
            )}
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
