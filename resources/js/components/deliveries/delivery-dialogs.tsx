import { router } from '@inertiajs/react';
import { useState } from 'react';
import * as z from 'zod';
import { DateField } from '@/components/form/date-field';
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
import { isoDate } from '@/lib/zod';
import {
    delivered,
    note as noteRoute,
    postpone,
    reschedule,
} from '@/routes/deliveries';
import type { Delivery } from '@/types';

export type DeliveryDialogKind =
    | 'reschedule'
    | 'note'
    | 'delivered'
    | 'postpone';

type DeliveryDialogProps = {
    kind: DeliveryDialogKind | null;
    delivery: Delivery | null;
    onClose: () => void;
};

/**
 * The four small forms behind a delivery's menu: reschedule, note, mark
 * delivered and postpone. Each remounts when it opens, so it starts clean.
 */
export function DeliveryDialog({
    kind,
    delivery,
    onClose,
}: DeliveryDialogProps) {
    return (
        <Dialog
            open={kind !== null && delivery !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent>
                {kind === 'reschedule' && delivery && (
                    <RescheduleForm delivery={delivery} onClose={onClose} />
                )}
                {kind === 'note' && delivery && (
                    <NoteForm delivery={delivery} onClose={onClose} />
                )}
                {(kind === 'delivered' || kind === 'postpone') && delivery && (
                    <FinishForm
                        kind={kind}
                        delivery={delivery}
                        onClose={onClose}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

function Footer({
    submitting,
    onClose,
}: {
    submitting: boolean;
    onClose: () => void;
}) {
    const { t } = useTranslation();

    return (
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
    );
}

function RescheduleForm({
    delivery,
    onClose,
}: {
    delivery: Delivery;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [submitting, setSubmitting] = useState(false);
    const form = useZodForm({
        schema: z.object({ delivery_date: isoDate() }),
        defaultValues: { delivery_date: delivery.delivery_date },
    });

    const submit = form.handleSubmit((data) => {
        router.put(reschedule.url(delivery.id), data, {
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
                    {t('deliveries.reschedule_title', {
                        number: `#${delivery.number}`,
                    })}
                </DialogTitle>
                <DialogDescription>
                    {t('deliveries.reschedule_hint')}
                </DialogDescription>
            </DialogHeader>
            <DateField
                control={form.control}
                name="delivery_date"
                label={t('deliveries.new_date')}
                min={delivery.order_date}
                required
            />
            <Footer submitting={submitting} onClose={onClose} />
        </form>
    );
}

function NoteForm({
    delivery,
    onClose,
}: {
    delivery: Delivery;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [submitting, setSubmitting] = useState(false);
    const form = useZodForm({
        schema: z.object({ note: z.string().trim().max(2000) }),
        defaultValues: { note: delivery.note ?? '' },
    });

    const submit = form.handleSubmit((data) => {
        router.put(
            noteRoute.url(delivery.id),
            { note: data.note || null },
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
                    {t('deliveries.note_title', {
                        number: `#${delivery.number}`,
                    })}
                </DialogTitle>
                <DialogDescription>
                    {t('deliveries.note_hint')}
                </DialogDescription>
            </DialogHeader>
            <TextareaField
                control={form.control}
                name="note"
                label={t('fields.delivery_note')}
                dir="auto"
                rows={4}
            />
            <Footer submitting={submitting} onClose={onClose} />
        </form>
    );
}

function FinishForm({
    kind,
    delivery,
    onClose,
}: {
    kind: 'delivered' | 'postpone';
    delivery: Delivery;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [submitting, setSubmitting] = useState(false);
    // Postponing needs a reason; marking delivered doesn't.
    const form = useZodForm({
        schema: z.object({
            note:
                kind === 'postpone'
                    ? z.string().trim().min(1).max(2000)
                    : z.string().trim().max(2000),
        }),
        defaultValues: { note: '' },
    });

    const submit = form.handleSubmit((data) => {
        const route = kind === 'postpone' ? postpone : delivered;

        router.post(
            route.url(delivery.id),
            { note: data.note || null },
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
                    {t(`deliveries.${kind}_title`, {
                        number: `#${delivery.number}`,
                    })}
                </DialogTitle>
                <DialogDescription>
                    {t(`deliveries.${kind}_hint`)}
                </DialogDescription>
            </DialogHeader>
            <TextareaField
                control={form.control}
                name="note"
                label={
                    kind === 'postpone'
                        ? t('deliveries.postpone_reason')
                        : `${t('fields.notes')} (${t('common.optional')})`
                }
                required={kind === 'postpone'}
                dir="auto"
                rows={3}
            />
            <Footer submitting={submitting} onClose={onClose} />
        </form>
    );
}
