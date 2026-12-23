import { router } from '@inertiajs/react';
import { useId, useMemo, useState } from 'react';
import { Controller } from 'react-hook-form';
import * as z from 'zod';
import { DateField } from '@/components/form/date-field';
import { TextareaField } from '@/components/form/form-fields';
import { QuantityStepperField } from '@/components/form/quantity-stepper-field';
import { PreformPicker } from '@/components/preforms/preform-picker';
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
import type { TranslateFn } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import type { TranslationKey } from '@/lib/i18n';
import { todayIsoDate } from '@/lib/format';
import { pastIsoDate } from '@/lib/zod';
import { status as statusRoute } from '@/routes/warehouse/stock';
import type { PreformOption, StockItem, StockStatus } from '@/types';

const copy: Record<
    StockStatus,
    {
        title: TranslationKey;
        description: TranslationKey;
        date: TranslationKey;
        action: TranslationKey;
    }
> = {
    sold: {
        title: 'warehouse.stock.sold_title',
        description: 'warehouse.stock.sold_description',
        date: 'warehouse.stock.date_sold',
        action: 'warehouse.stock.mark_sold',
    },
    removed: {
        title: 'warehouse.stock.removed_title',
        description: 'warehouse.stock.removed_description',
        date: 'warehouse.stock.date_removed',
        action: 'warehouse.stock.mark_removed',
    },
    in_stock: {
        title: 'warehouse.stock.back_title',
        description: 'warehouse.stock.back_description',
        date: 'fields.date',
        action: 'warehouse.stock.put_back',
    },
};

/**
 * Sell a piece of stock (optionally to a preform), take it out of stock, or put
 * it back, on a date (today by default).
 */
export function StockStatusDialog({
    item,
    status,
    onOpenChange,
}: {
    item: StockItem;
    /** The status to move to; null closes the dialog. */
    status: StockStatus | null;
    onOpenChange: (open: boolean) => void;
}) {
    const { t } = useTranslation();

    return (
        <Dialog open={status !== null} onOpenChange={onOpenChange}>
            <DialogContent>
                {status && (
                    <>
                        <DialogHeader>
                            <DialogTitle>
                                {t(copy[status].title, { name: item.name })}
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

function makeSchema(t: TranslateFn) {
    return z.object({
        date: pastIsoDate(t('zod.date_future')),
        preform: z.custom<PreformOption | null>(),
        note: z.string().trim().max(2000),
        quantity: z.number().int().min(1),
    });
}

function StatusForm({
    item,
    status,
    onDone,
}: {
    item: StockItem;
    status: StockStatus;
    onDone: () => void;
}) {
    const { t } = useTranslation();
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);
    const schema = useMemo(() => makeSchema(t), [t]);
    const form = useZodForm({
        schema,
        defaultValues: {
            date: todayIsoDate(),
            preform: null,
            note: '',
            quantity: item.quantity,
        },
    });
    const putBack = status === 'in_stock';

    const submit = form.handleSubmit((data) =>
        router.put(
            statusRoute.url(item.id),
            {
                status,
                date: data.date,
                preform_id:
                    status === 'sold' ? (data.preform?.id ?? null) : null,
                note: data.note || null,
                // Missing means all of them.
                ...(!putBack && item.quantity > 1
                    ? { quantity: data.quantity }
                    : {}),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSubmitting(true),
                onFinish: () => setSubmitting(false),
                onSuccess: () => onDone(),
                onError: (errors) =>
                    form.setServerErrors(
                        Object.fromEntries(
                            Object.entries(errors).map(([key, message]) => [
                                key === 'preform_id' ? 'preform' : key,
                                message,
                            ]),
                        ),
                    ),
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
                {!putBack && (
                    <DateField
                        control={form.control}
                        name="date"
                        label={t(copy[status].date)}
                        min={item.stocked_on}
                        max={todayIsoDate()}
                        required
                    />
                )}
                {!putBack && item.quantity > 1 && (
                    <QuantityStepperField
                        control={form.control}
                        name="quantity"
                        label={t('warehouse.stock.quantity_to_move')}
                        description={t(
                            'warehouse.stock.quantity_to_move_hint',
                            {
                                count: item.quantity,
                            },
                        )}
                        max={item.quantity}
                    />
                )}
                {status === 'sold' && (
                    <Controller
                        control={form.control}
                        name="preform"
                        render={({ field, fieldState }) => (
                            <Field data-invalid={fieldState.invalid}>
                                <FieldLabel htmlFor={`${formId}-preform`}>
                                    {`${t('fields.preform')} (${t('common.optional')})`}
                                </FieldLabel>
                                <PreformPicker
                                    id={`${formId}-preform`}
                                    value={field.value as PreformOption | null}
                                    onChange={field.onChange}
                                    onBlur={field.onBlur}
                                    invalid={fieldState.invalid}
                                />
                                <FieldError errors={[fieldState.error]} />
                            </Field>
                        )}
                    />
                )}
                {!putBack && (
                    <TextareaField
                        control={form.control}
                        name="note"
                        label={t('fields.notes')}
                        dir="auto"
                        rows={2}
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
                <Button type="submit" form={formId} disabled={submitting}>
                    {submitting && <Spinner />}
                    {t(copy[status].action)}
                </Button>
            </DialogFooter>
        </>
    );
}
