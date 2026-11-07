import { router } from '@inertiajs/react';
import { useId, useState } from 'react';
import * as z from 'zod';
import { DateField } from '@/components/form/date-field';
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
import { isoDate } from '@/lib/zod';
import { status as statusRoute } from '@/routes/showroom-display';
import type { DisplayStatus, ShowroomDisplayItem } from '@/types';

const copy: Record<
    DisplayStatus,
    {
        title: TranslationKey;
        description: TranslationKey;
        date: TranslationKey;
        action: TranslationKey;
    }
> = {
    sold: {
        title: 'showroom_display.sold_title',
        description: 'showroom_display.sold_description',
        date: 'showroom_display.date_sold',
        action: 'showroom_display.mark_sold',
    },
    removed: {
        title: 'showroom_display.removed_title',
        description: 'showroom_display.removed_description',
        date: 'showroom_display.date_removed',
        action: 'showroom_display.mark_removed',
    },
    on_display: {
        title: 'showroom_display.back_title',
        description: 'showroom_display.back_description',
        date: 'showroom_display.date_back',
        action: 'showroom_display.put_back',
    },
};

const schema = z.object({ date: isoDate() });

/**
 * Mark a display item as sold or removed, or put it back on display, on a
 * date (today by default).
 */
export function DisplayStatusDialog({
    item,
    status,
    onOpenChange,
}: {
    item: ShowroomDisplayItem;
    /** The status to move to; null closes the dialog. */
    status: DisplayStatus | null;
    onOpenChange: (open: boolean) => void;
}) {
    const { t } = useTranslation();
    const name = item.model?.name ?? '';

    return (
        <Dialog open={status !== null} onOpenChange={onOpenChange}>
            <DialogContent>
                {status && (
                    <>
                        <DialogHeader>
                            <DialogTitle>
                                {t(copy[status].title, { name })}
                            </DialogTitle>
                            <DialogDescription>
                                {t(copy[status].description)}
                            </DialogDescription>
                        </DialogHeader>
                        <StatusForm
                            item={item}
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
    item,
    status,
    onDone,
}: {
    item: ShowroomDisplayItem;
    status: DisplayStatus;
    onDone: () => void;
}) {
    const { t } = useTranslation();
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);
    const form = useZodForm({
        schema,
        defaultValues: { date: todayIsoDate() },
    });

    const submit = form.handleSubmit((data) =>
        router.put(
            statusRoute.url(item.id),
            { status, date: data.date },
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
            <form id={formId} onSubmit={submit} noValidate>
                <DateField
                    control={form.control}
                    name="date"
                    label={t(copy[status].date)}
                    required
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
                    {t(copy[status].action)}
                </Button>
            </DialogFooter>
        </>
    );
}
