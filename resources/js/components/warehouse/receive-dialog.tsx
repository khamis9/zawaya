import { router } from '@inertiajs/react';
import { useId, useState } from 'react';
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
import { todayIsoDate } from '@/lib/format';
import { pastIsoDate } from '@/lib/zod';
import { store } from '@/routes/warehouse/receipt';

/** What the dialog needs of a preform: its number, order date and any receipt already recorded. */
export type ReceivableOrder = {
    id: number;
    number: number;
    order_date: string;
    received_on?: string | null;
    note?: string | null;
};

/**
 * Record that the goods for a preform arrived in the warehouse: the date (today
 * by default) and an optional note. Used on the warehouse list and on the
 * preform page; with a receipt already recorded it edits it instead.
 */
export function ReceiveDialog({
    order,
    onClose,
}: {
    /** The preform to receive; null closes the dialog. */
    order: ReceivableOrder | null;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const editing = Boolean(order?.received_on);

    return (
        <Dialog
            open={order !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent>
                {order && (
                    <>
                        <DialogHeader>
                            <DialogTitle>
                                {t(
                                    editing
                                        ? 'warehouse.receive.edit_title'
                                        : 'warehouse.receive.title',
                                    { number: `#${order.number}` },
                                )}
                            </DialogTitle>
                            <DialogDescription>
                                {t('warehouse.receive.description')}
                            </DialogDescription>
                        </DialogHeader>
                        <ReceiveForm
                            key={order.id}
                            order={order}
                            editing={editing}
                            onDone={onClose}
                        />
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}

function ReceiveForm({
    order,
    editing,
    onDone,
}: {
    order: ReceivableOrder;
    editing: boolean;
    onDone: () => void;
}) {
    const { t } = useTranslation();
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);
    const form = useZodForm({
        schema: z.object({
            received_on: pastIsoDate(t('zod.date_future')),
            note: z.string().trim().max(2000),
        }),
        defaultValues: {
            received_on: order.received_on ?? todayIsoDate(),
            note: order.note ?? '',
        },
    });

    const submit = form.handleSubmit((data) =>
        router.post(
            store.url(order.id),
            { received_on: data.received_on, note: data.note || null },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSubmitting(true),
                onFinish: () => setSubmitting(false),
                onSuccess: () => onDone(),
                onError: (errors) => form.setServerErrors(errors),
            },
        ),
    );

    return (
        <>
            <form
                id={formId}
                onSubmit={submit}
                noValidate
                className="grid gap-4"
            >
                <DateField
                    control={form.control}
                    name="received_on"
                    label={t('fields.received_on')}
                    min={order.order_date}
                    max={todayIsoDate()}
                    required
                />
                <TextareaField
                    control={form.control}
                    name="note"
                    label={t('fields.notes')}
                    description={t('warehouse.receive.note_hint')}
                    dir="auto"
                    rows={3}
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
                    {t(editing ? 'common.save' : 'warehouse.receive.action')}
                </Button>
            </DialogFooter>
        </>
    );
}
