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
import { todayIsoDate } from '@/lib/format';
import { pastIsoDate } from '@/lib/zod';
import { returnToShowroom } from '@/routes/warehouse/stock';
import type { StockItem } from '@/types';

/**
 * Take stock that came from the showroom floor back to it: the display item
 * goes back on display from the chosen date and this stock item is marked
 * removed.
 */
export function ReturnToShowroomDialog({
    item,
    open,
    onOpenChange,
}: {
    item: StockItem;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const { t } = useTranslation();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {t('warehouse.stock.return_title', {
                            name: item.name,
                        })}
                    </DialogTitle>
                    <DialogDescription>
                        {t('warehouse.stock.return_description')}
                    </DialogDescription>
                </DialogHeader>
                <ReturnForm item={item} onDone={() => onOpenChange(false)} />
            </DialogContent>
        </Dialog>
    );
}

function ReturnForm({ item, onDone }: { item: StockItem; onDone: () => void }) {
    const { t } = useTranslation();
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);
    const schema = useMemo(
        () =>
            z.object({
                date: pastIsoDate(t('zod.date_future')),
                note: z.string().trim().max(2000),
            }),
        [t],
    );
    const form = useZodForm({
        schema,
        defaultValues: { date: todayIsoDate(), note: '' },
    });

    const submit = form.handleSubmit((data) =>
        router.put(
            returnToShowroom.url(item.id),
            { date: data.date, note: data.note || null },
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
                    name="date"
                    label={t('showroom_display.date_back')}
                    min={item.stocked_on}
                    max={todayIsoDate()}
                    required
                />
                <TextareaField
                    control={form.control}
                    name="note"
                    label={t('fields.notes')}
                    dir="auto"
                    rows={2}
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
                    {t('warehouse.stock.return_to_showroom')}
                </Button>
            </DialogFooter>
        </>
    );
}
