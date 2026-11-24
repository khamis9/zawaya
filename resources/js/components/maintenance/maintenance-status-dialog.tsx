import { router } from '@inertiajs/react';
import { useId, useMemo, useState } from 'react';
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
import type { TranslationKey } from '@/lib/i18n';
import { todayIsoDate } from '@/lib/format';
import { isoDate, pastIsoDate } from '@/lib/zod';
import { status as statusRoute } from '@/routes/maintenance';
import type { MaintenanceRequest, MaintenanceStatus } from '@/types';

type Copy = {
    title: TranslationKey;
    description: TranslationKey;
    action: TranslationKey;
    /** The date asked for, if any. */
    date?: TranslationKey;
    /** The note asked for (required), if any. */
    note?: TranslationKey;
    noteHint?: TranslationKey;
};

const copy: Record<MaintenanceStatus, Copy> = {
    scheduled: {
        title: 'maintenance.schedule.title',
        description: 'maintenance.schedule.description',
        action: 'maintenance.schedule.action',
        date: 'fields.visit_date',
    },
    done: {
        title: 'maintenance.done.title',
        description: 'maintenance.done.description',
        action: 'maintenance.done.action',
        date: 'fields.completed_on',
        note: 'fields.resolution_note',
        noteHint: 'maintenance.done.note_hint',
    },
    cancelled: {
        title: 'maintenance.cancel.title',
        description: 'maintenance.cancel.description',
        action: 'maintenance.cancel.action',
        note: 'fields.cancel_reason',
    },
    open: {
        title: 'maintenance.reopen.title',
        description: 'maintenance.reopen.description',
        action: 'maintenance.reopen.action',
    },
};

/**
 * Schedule a visit (a date), finish a request (when, and what was done),
 * cancel it (why) or reopen it.
 */
export function MaintenanceStatusDialog({
    request,
    status,
    onOpenChange,
}: {
    request: MaintenanceRequest;
    /** The status to move to; null closes the dialog. */
    status: MaintenanceStatus | null;
    onOpenChange: (open: boolean) => void;
}) {
    const { t } = useTranslation();

    return (
        <Dialog open={status !== null} onOpenChange={onOpenChange}>
            <DialogContent>
                {status && (
                    <>
                        <DialogHeader>
                            <DialogTitle>{t(copy[status].title)}</DialogTitle>
                            <DialogDescription>
                                {t(copy[status].description)}
                            </DialogDescription>
                        </DialogHeader>
                        <StatusForm
                            request={request}
                            status={status}
                            onDone={() => onOpenChange(false)}
                        />
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}

function StatusForm({
    request,
    status,
    onDone,
}: {
    request: MaintenanceRequest;
    status: MaintenanceStatus;
    onDone: () => void;
}) {
    const { t } = useTranslation();
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);
    const text = copy[status];

    const schema = useMemo(
        () =>
            z.object({
                date: text.date
                    ? status === 'done'
                        ? pastIsoDate(t('zod.date_future'))
                        : isoDate()
                    : z.string(),
                note: text.note
                    ? z.string().trim().min(1, t('zod.required')).max(2000)
                    : z.string().trim().max(2000),
            }),
        [t, status, text.date, text.note],
    );

    const form = useZodForm({
        schema,
        defaultValues: {
            date:
                status === 'scheduled'
                    ? (request.visit_on ?? todayIsoDate())
                    : todayIsoDate(),
            note: '',
        },
    });

    const submit = form.handleSubmit((data) =>
        router.put(
            statusRoute.url(request.id),
            {
                status,
                date: text.date ? data.date : null,
                note: text.note ? data.note : null,
            },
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
                {text.date && (
                    <DateField
                        control={form.control}
                        name="date"
                        label={t(text.date)}
                        min={request.requested_on}
                        max={status === 'done' ? todayIsoDate() : undefined}
                        required
                    />
                )}
                {text.note && (
                    <TextareaField
                        control={form.control}
                        name="note"
                        label={t(text.note)}
                        description={
                            text.noteHint ? t(text.noteHint) : undefined
                        }
                        dir="auto"
                        rows={3}
                        required
                    />
                )}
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
                    variant={status === 'cancelled' ? 'destructive' : 'default'}
                    disabled={submitting}
                >
                    {submitting && <Spinner />}
                    {t(text.action)}
                </Button>
            </DialogFooter>
        </>
    );
}
