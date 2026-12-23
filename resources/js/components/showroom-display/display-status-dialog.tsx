import { router } from '@inertiajs/react';
import { useId, useMemo, useState } from 'react';
import { Controller, useWatch } from 'react-hook-form';
import * as z from 'zod';
import { CustomerPicker } from '@/components/customers/customer-picker';
import { DateField } from '@/components/form/date-field';
import { ChoiceField } from '@/components/form/form-fields';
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
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Spinner } from '@/components/ui/spinner';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { displayItemName } from '@/lib/catalog';
import { todayIsoDate } from '@/lib/format';
import type { TranslationKey } from '@/lib/i18n';
import { isoDate, pastIsoDate } from '@/lib/zod';
import { status as statusRoute } from '@/routes/showroom-display';
import type {
    Customer,
    DisplayStatus,
    PreformOption,
    ShowroomDisplayItem,
} from '@/types';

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
    // Stored as "removed"; the screens say "moved to warehouse".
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

/**
 * Mark a display item as sold (to a customer, optionally on one of their
 * preforms), move it to the warehouse, or put it back on display, on a date
 * (today by default).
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
    const name = displayItemName(item);
    const backFromWarehouse =
        status === 'on_display' &&
        item.status === 'removed' &&
        item.stock_item != null;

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
                                {backFromWarehouse
                                    ? t(
                                          'showroom_display.back_from_warehouse_description',
                                      )
                                    : t(copy[status].description)}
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
    const selling = status === 'sold';

    const schema = useMemo(
        () =>
            z
                .object({
                    // A sale or a move has happened: today at the latest.
                    date:
                        status === 'on_display'
                            ? isoDate()
                            : pastIsoDate(t('zod.date_future')),
                    customer: z.custom<Customer | null>(),
                    preform: z.custom<PreformOption | null>(),
                    sale_channel: z.enum(['retail', 'wholesale']),
                    quantity: z.number().int().min(1),
                })
                .superRefine((values, context) => {
                    if (selling && !values.customer) {
                        context.addIssue({
                            code: 'custom',
                            path: ['customer'],
                            message: t('zod.required'),
                        });
                    }
                }),
        [selling, status, t],
    );

    const form = useZodForm({
        schema,
        defaultValues: {
            date: todayIsoDate(),
            customer: null,
            preform: null,
            sale_channel: 'retail',
            quantity: item.quantity ?? 1,
        },
    });

    const customer = useWatch({
        control: form.control,
        name: 'customer',
    }) as Customer | null;

    const submit = form.handleSubmit((data) =>
        router.put(
            statusRoute.url(item.id),
            {
                status,
                date: data.date,
                ...(selling
                    ? {
                          customer_id: data.customer?.id,
                          preform_id: data.preform?.id ?? null,
                          sale_channel: data.sale_channel,
                          // Missing means all of them.
                          ...((item.quantity ?? 1) > 1
                              ? { quantity: data.quantity }
                              : {}),
                      }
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
                                key === 'customer_id'
                                    ? 'customer'
                                    : key === 'preform_id'
                                      ? 'preform'
                                      : key,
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
                {selling && (
                    <>
                        <ChoiceField
                            control={form.control}
                            name="sale_channel"
                            label={t('showroom_display.sale_channel')}
                            required
                            options={[
                                {
                                    value: 'retail',
                                    label: t(
                                        'showroom_display.sale_channel_retail',
                                    ),
                                },
                                {
                                    value: 'wholesale',
                                    label: t(
                                        'showroom_display.sale_channel_wholesale',
                                    ),
                                },
                            ]}
                        />
                        <Controller
                            control={form.control}
                            name="customer"
                            render={({ field, fieldState }) => (
                                <Field data-invalid={fieldState.invalid}>
                                    <FieldLabel htmlFor={`${formId}-customer`}>
                                        {t('showroom_display.sold_to')}
                                        <span
                                            aria-hidden="true"
                                            className="text-caramel-ink"
                                        >
                                            *
                                        </span>
                                    </FieldLabel>
                                    <CustomerPicker
                                        id={`${formId}-customer`}
                                        value={field.value as Customer | null}
                                        onChange={(next) => {
                                            field.onChange(next);

                                            // The preform is always one of this customer's.
                                            form.setValue('preform', null);
                                        }}
                                        onBlur={field.onBlur}
                                        invalid={fieldState.invalid}
                                        required
                                    />
                                    <FieldError errors={[fieldState.error]} />
                                </Field>
                            )}
                        />
                        {customer && (
                            <Controller
                                control={form.control}
                                name="preform"
                                render={({ field, fieldState }) => (
                                    <Field data-invalid={fieldState.invalid}>
                                        <FieldLabel
                                            htmlFor={`${formId}-preform`}
                                        >
                                            {`${t('fields.preform')} (${t('common.optional')})`}
                                        </FieldLabel>
                                        <PreformPicker
                                            id={`${formId}-preform`}
                                            customerId={customer.id}
                                            value={
                                                field.value as PreformOption | null
                                            }
                                            onChange={field.onChange}
                                            onBlur={field.onBlur}
                                            invalid={fieldState.invalid}
                                        />
                                        <FieldDescription>
                                            {t(
                                                'showroom_display.sold_preform_hint',
                                            )}
                                        </FieldDescription>
                                        <FieldError
                                            errors={[fieldState.error]}
                                        />
                                    </Field>
                                )}
                            />
                        )}
                    </>
                )}
                {selling && (item.quantity ?? 1) > 1 && (
                    <QuantityStepperField
                        control={form.control}
                        name="quantity"
                        label={t('showroom_display.quantity_to_sell')}
                        description={t(
                            'showroom_display.quantity_to_sell_hint',
                            { count: item.quantity },
                        )}
                        max={item.quantity}
                    />
                )}
                <DateField
                    control={form.control}
                    name="date"
                    label={t(copy[status].date)}
                    max={status === 'on_display' ? undefined : todayIsoDate()}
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
