import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { useWatch } from 'react-hook-form';
import * as z from 'zod';
import { DateField } from '@/components/form/date-field';
import {
    CheckboxField,
    MoneyField,
    TextareaField,
} from '@/components/form/form-fields';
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
import { getJson } from '@/lib/http';
import { formatDate, formatMoney, todayIsoDate } from '@/lib/format';
import { toCents } from '@/lib/preforms';
import { cn } from '@/lib/utils';
import { isoDate, moneyString } from '@/lib/zod';
import {
    destroy,
    preview as previewRoute,
    store,
} from '@/routes/cash-box/closings';
import type { CashBoxClosing } from '@/types';

type Preview = { expected_cash: string; whish: string; closed: boolean };

/**
 * Close a day: shows what the box says the drawer holds at the end of that
 * day, takes the counted cash and shows the difference as it is typed. The
 * difference is only recorded as an adjustment when the box is ticked.
 */
export function CloseDayDialog({
    open,
    initialDate,
    onClose,
}: {
    open: boolean;
    initialDate: string;
    onClose: () => void;
}) {
    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent className="max-h-[calc(100dvh-2rem)] overflow-y-auto">
                {open && (
                    <CloseDayForm initialDate={initialDate} onClose={onClose} />
                )}
            </DialogContent>
        </Dialog>
    );
}

function CloseDayForm({
    initialDate,
    onClose,
}: {
    initialDate: string;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [submitting, setSubmitting] = useState(false);
    const [preview, setPreview] = useState<Preview | null>(null);
    const form = useZodForm({
        schema: z.object({
            date: isoDate(),
            counted_cash: moneyString(t('zod.money'), { required: true }),
            note: z.string().trim().max(2000),
            record_difference: z.boolean(),
        }),
        defaultValues: {
            date: initialDate,
            counted_cash: '',
            note: '',
            record_difference: false,
        },
    });

    const date = useWatch({ control: form.control, name: 'date' });
    const counted = useWatch({ control: form.control, name: 'counted_cash' });

    useEffect(() => {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(date)) {
            return;
        }

        const controller = new AbortController();
        getJson<Preview>(
            previewRoute.url({ query: { date } }),
            controller.signal,
        )
            .then(setPreview)
            .catch(() => undefined);

        return () => controller.abort();
    }, [date]);

    const expectedCents = preview ? toCents(preview.expected_cash) : null;
    const hasCount = /^\d+(\.\d{1,2})?$/.test(counted);
    const difference =
        expectedCents !== null && hasCount
            ? toCents(counted) - expectedCents
            : null;

    const submit = form.handleSubmit((data) => {
        router.post(store.url(), data, {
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
                <DialogTitle>{t('cash_box.closing.title')}</DialogTitle>
                <DialogDescription>
                    {t('cash_box.closing.description')}
                </DialogDescription>
            </DialogHeader>
            <DateField
                control={form.control}
                name="date"
                label={t('cash_box.closing.date')}
                required
                max={todayIsoDate()}
            />
            <dl className="grid gap-1 rounded-lg bg-muted p-3 text-sm">
                <div className="flex justify-between gap-3">
                    <dt className="text-muted-foreground">
                        {t('cash_box.closing.expected')}
                    </dt>
                    <dd className="font-medium tabular">
                        {preview ? formatMoney(preview.expected_cash) : ''}
                    </dd>
                </div>
                <div className="flex justify-between gap-3">
                    <dt className="text-muted-foreground">
                        {t('cash_box.closing.whish')}
                    </dt>
                    <dd className="tabular">
                        {preview ? formatMoney(preview.whish) : ''}
                    </dd>
                </div>
            </dl>
            <MoneyField
                control={form.control}
                name="counted_cash"
                label={t('cash_box.closing.counted')}
                required
            />
            {difference !== null && (
                <p
                    className={cn(
                        'text-sm tabular',
                        difference !== 0 && 'font-medium text-danger',
                    )}
                >
                    {difference === 0
                        ? t('cash_box.closing.difference_ok')
                        : `${t('cash_box.closing.difference')}: ${formatMoney(
                              (difference / 100).toFixed(2),
                          )}`}
                </p>
            )}
            {difference !== null && difference !== 0 && (
                <CheckboxField
                    control={form.control}
                    name="record_difference"
                    label={t('cash_box.closing.record_difference')}
                    description={t('cash_box.closing.record_difference_hint')}
                />
            )}
            <TextareaField
                control={form.control}
                name="note"
                label={t('cash_box.closing.note')}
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
                <Button
                    type="submit"
                    disabled={submitting || preview?.closed === true}
                >
                    {submitting && <Spinner />}
                    {t('cash_box.closing.close_day')}
                </Button>
            </DialogFooter>
        </form>
    );
}

/** Admin only: remove a closing so the day can be closed again. */
export function ReopenDayDialog({
    closing,
    onClose,
}: {
    closing: CashBoxClosing | null;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [submitting, setSubmitting] = useState(false);

    return (
        <Dialog
            open={closing !== null}
            onOpenChange={(next) => !next && onClose()}
        >
            <DialogContent>
                {closing && (
                    <>
                        <DialogHeader>
                            <DialogTitle>
                                {t('cash_box.closing.reopen_title', {
                                    date: formatDate(closing.date),
                                })}
                            </DialogTitle>
                            <DialogDescription>
                                {t('cash_box.closing.reopen_hint')}
                            </DialogDescription>
                        </DialogHeader>
                        <DialogFooter>
                            <Button
                                variant="outline"
                                disabled={submitting}
                                onClick={onClose}
                            >
                                {t('common.cancel')}
                            </Button>
                            <Button
                                disabled={submitting}
                                onClick={() =>
                                    router.delete(destroy.url(closing.id), {
                                        preserveScroll: true,
                                        onStart: () => setSubmitting(true),
                                        onFinish: () => setSubmitting(false),
                                        onSuccess: onClose,
                                    })
                                }
                            >
                                {submitting && <Spinner />}
                                {t('cash_box.closing.reopen')}
                            </Button>
                        </DialogFooter>
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}
