import { router } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useId, useMemo, useState } from 'react';
import { Controller, useFieldArray, useWatch } from 'react-hook-form';
import * as z from 'zod';
import { CustomerPicker } from '@/components/customers/customer-picker';
import { DateField } from '@/components/form/date-field';
import {
    MoneyField,
    TextareaField,
    TextField,
} from '@/components/form/form-fields';
import { QuantityStepper } from '@/components/form/quantity-stepper';
import { Money } from '@/components/money';
import { PreformPicker } from '@/components/preforms/preform-picker';
import { ResourceSheet, ResourceSheetForm } from '@/components/resource-sheet';
import { SupplierPicker } from '@/components/suppliers/supplier-picker';
import type { SupplierOption } from '@/components/suppliers/supplier-picker';
import { Button } from '@/components/ui/button';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { formatDate, todayIsoDate } from '@/lib/format';
import { fromCents, toCents } from '@/lib/preforms';
import { isoDate, moneyString, optionalIsoDate } from '@/lib/zod';
import { store, update } from '@/routes/supplier-orders';
import type { Customer, PreformOption, SupplierOrder } from '@/types';

type SupplierOrderSheetProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Edit this order. */
    order?: SupplierOrder;
    /** Start a new order for this supplier (from the supplier's page). */
    supplier?: SupplierOption;
    /** Start a new order for this preform. */
    preform?: PreformOption;
};

/**
 * Place an order with an outside supplier, or edit one still waiting for its
 * goods: supplier, an optional customer or preform, dates, the voucher number
 * and the lines. The total shown is a preview; the server works it out.
 */
export function SupplierOrderSheet({
    open,
    onOpenChange,
    ...props
}: SupplierOrderSheetProps) {
    return (
        <ResourceSheet open={open} onOpenChange={onOpenChange} size="wide">
            <OrderForm {...props} onClose={() => onOpenChange(false)} />
        </ResourceSheet>
    );
}

type LineRow = {
    id: number | null;
    description: string;
    quantity: number;
    unit_price: string;
};

const emptyLine = (): LineRow => ({
    id: null,
    description: '',
    quantity: 1,
    unit_price: '',
});

function OrderForm({
    order,
    supplier,
    preform,
    onClose,
}: Omit<SupplierOrderSheetProps, 'open' | 'onOpenChange'> & {
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);
    const [linesError, setLinesError] = useState<string | null>(null);

    const schema = useMemo(
        () =>
            z
                .object({
                    supplier: z
                        .custom<SupplierOption | null>()
                        .refine((value) => value !== null, {
                            message: t('zod.required'),
                        }),
                    customer: z.custom<Customer | null>(),
                    preform: z.custom<PreformOption | null>(),
                    ordered_on: isoDate(),
                    expected_on: optionalIsoDate(),
                    voucher_number: z.string().trim().max(60),
                    notes: z.string().trim().max(5000),
                    lines: z
                        .array(
                            z.object({
                                id: z.number().nullable(),
                                description: z.string().trim().min(1).max(300),
                                quantity: z.number().int().min(1).max(99999),
                                unit_price: moneyString(t('zod.money'), {
                                    required: true,
                                }),
                            }),
                        )
                        .min(1),
                })
                .superRefine((values, context) => {
                    if (
                        values.expected_on &&
                        values.expected_on < values.ordered_on
                    ) {
                        context.addIssue({
                            code: 'custom',
                            path: ['expected_on'],
                            message: t('zod.date_before', {
                                date: formatDate(values.ordered_on),
                            }),
                        });
                    }
                }),
        [t],
    );

    const form = useZodForm({
        schema,
        defaultValues: {
            supplier:
                (order?.supplier as SupplierOption | undefined) ??
                supplier ??
                null,
            customer: order?.customer ?? null,
            preform: order?.preform
                ? {
                      id: order.preform.id,
                      number: order.preform.number,
                      customer_id: order.preform.customer_id,
                      customer_name: order.customer?.name ?? '',
                  }
                : (preform ?? null),
            ordered_on: order?.ordered_on ?? todayIsoDate(),
            expected_on: order?.expected_on ?? '',
            voucher_number: order?.voucher_number ?? '',
            notes: order?.notes ?? '',
            lines: order?.lines?.map((line) => ({
                id: line.id,
                description: line.description,
                quantity: line.quantity,
                unit_price: line.unit_price,
            })) ?? [emptyLine()],
        },
    });

    const lines = useFieldArray({ control: form.control, name: 'lines' });
    const watched = useWatch({ control: form.control, name: 'lines' });
    const chosenPreform = useWatch({
        control: form.control,
        name: 'preform',
    }) as PreformOption | null;
    const orderedOn = useWatch({ control: form.control, name: 'ordered_on' });

    const totalCents = watched.reduce(
        (sum, line) => sum + toCents(line.unit_price) * (line.quantity || 0),
        0,
    );

    const submit = form.handleSubmit((data) => {
        setLinesError(null);

        const payload = {
            supplier_id: data.supplier?.id,
            // A preform brings its own customer.
            customer_id: data.preform ? null : (data.customer?.id ?? null),
            preform_id: data.preform?.id ?? null,
            ordered_on: data.ordered_on,
            expected_on: data.expected_on || null,
            voucher_number: data.voucher_number || null,
            notes: data.notes || null,
            lines: data.lines.map((line) => ({
                id: line.id,
                description: line.description,
                quantity: line.quantity,
                unit_price: line.unit_price,
            })),
        };

        const options = {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setSubmitting(true),
            onFinish: () => setSubmitting(false),
            onSuccess: () => onClose(),
            onError: (errors: Record<string, string>) => {
                const mapped: Record<string, string> = {};

                for (const [key, message] of Object.entries(errors)) {
                    if (key === 'lines') {
                        setLinesError(message);
                    } else if (key === 'supplier_id') {
                        mapped.supplier = message;
                    } else if (key === 'customer_id') {
                        mapped.customer = message;
                    } else if (key === 'preform_id') {
                        mapped.preform = message;
                    } else {
                        mapped[key] = message;
                    }
                }

                form.setServerErrors(mapped);
            },
        };

        if (order) {
            router.put(update.url(order.id), payload, options);
        } else {
            router.post(store.url(), payload, options);
        }
    });

    return (
        <ResourceSheetForm
            title={
                order
                    ? t('common.edit_named', { name: order.number })
                    : t('supplier_orders.new')
            }
            description={t('supplier_orders.form_hint')}
            formId={formId}
            submitting={submitting}
            onCancel={onClose}
        >
            <form
                id={formId}
                onSubmit={submit}
                noValidate
                className="grid gap-5"
            >
                <Controller
                    control={form.control}
                    name="supplier"
                    render={({ field, fieldState }) => (
                        <Field data-invalid={fieldState.invalid}>
                            <FieldLabel htmlFor={`${formId}-supplier`}>
                                {t('fields.supplier')}
                                <span
                                    aria-hidden="true"
                                    className="text-caramel-ink"
                                >
                                    *
                                </span>
                            </FieldLabel>
                            <SupplierPicker
                                id={`${formId}-supplier`}
                                value={field.value as SupplierOption | null}
                                onChange={field.onChange}
                                onBlur={field.onBlur}
                                invalid={fieldState.invalid}
                                required
                            />
                            <FieldError errors={[fieldState.error]} />
                        </Field>
                    )}
                />

                <div className="grid gap-5 sm:grid-cols-2">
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

                    {chosenPreform ? (
                        <div className="flex flex-col gap-1.5 text-sm">
                            <span className="font-medium">
                                {t('fields.customer')}
                            </span>
                            <p className="flex min-h-9 items-center rounded-lg bg-muted px-3 py-2 pointer-coarse:min-h-11">
                                <bdi>{chosenPreform.customer_name}</bdi>
                            </p>
                            <span className="text-xs text-muted-foreground">
                                {t('supplier_orders.customer_from_preform')}
                            </span>
                        </div>
                    ) : (
                        <Controller
                            control={form.control}
                            name="customer"
                            render={({ field, fieldState }) => (
                                <Field data-invalid={fieldState.invalid}>
                                    <FieldLabel htmlFor={`${formId}-customer`}>
                                        {`${t('fields.customer')} (${t('common.optional')})`}
                                    </FieldLabel>
                                    <CustomerPicker
                                        id={`${formId}-customer`}
                                        value={field.value as Customer | null}
                                        onChange={field.onChange}
                                        onBlur={field.onBlur}
                                        invalid={fieldState.invalid}
                                    />
                                    <FieldError errors={[fieldState.error]} />
                                </Field>
                            )}
                        />
                    )}
                </div>

                <div className="grid gap-5 sm:grid-cols-3">
                    <DateField
                        control={form.control}
                        name="ordered_on"
                        label={t('fields.order_date')}
                        required
                    />
                    <DateField
                        control={form.control}
                        name="expected_on"
                        label={t('fields.expected_receipt_date')}
                        min={orderedOn || undefined}
                    />
                    <TextField
                        control={form.control}
                        name="voucher_number"
                        label={t('fields.voucher_number')}
                        dir="ltr"
                        autoComplete="off"
                    />
                </div>

                <fieldset className="grid gap-3">
                    <legend className="mb-2 text-sm font-medium">
                        {t('fields.items')}
                    </legend>
                    {lines.fields.map((row, position) => {
                        const line = watched[position];
                        const lineTotal =
                            toCents(line?.unit_price) * (line?.quantity ?? 0);

                        return (
                            <div
                                key={row.id}
                                className="grid gap-3 rounded-lg border p-3"
                            >
                                <div className="flex items-end gap-2">
                                    <TextField
                                        control={form.control}
                                        name={`lines.${position}.description`}
                                        label={t(
                                            'supplier_orders.line_description',
                                        )}
                                        dir="auto"
                                        autoComplete="off"
                                        required
                                        className="min-w-0 flex-1"
                                    />
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        disabled={lines.fields.length === 1}
                                        onClick={() => lines.remove(position)}
                                        className="text-muted-foreground hover:text-destructive"
                                    >
                                        <Trash2 aria-hidden="true" />
                                        <span className="sr-only">
                                            {t('common.remove')}
                                        </span>
                                    </Button>
                                </div>
                                <div className="grid items-end gap-3 sm:grid-cols-[auto_minmax(0,1fr)_auto]">
                                    <div className="flex items-center justify-between gap-3 sm:flex-col sm:items-start sm:justify-end">
                                        <span className="text-sm text-muted-foreground">
                                            {t('fields.quantity')}
                                        </span>
                                        <QuantityStepper
                                            value={line?.quantity ?? 1}
                                            getValue={() =>
                                                form.getValues(
                                                    `lines.${position}.quantity`,
                                                ) ?? 1
                                            }
                                            onChange={(next) =>
                                                form.setValue(
                                                    `lines.${position}.quantity`,
                                                    next,
                                                )
                                            }
                                            label={t('fields.quantity')}
                                            min={1}
                                            max={99999}
                                        />
                                    </div>
                                    <MoneyField
                                        control={form.control}
                                        name={`lines.${position}.unit_price`}
                                        label={t('fields.unit_price')}
                                        required
                                    />
                                    <p className="flex items-baseline justify-between gap-3 text-sm sm:flex-col sm:items-end sm:justify-end sm:pb-2">
                                        <span className="text-muted-foreground">
                                            {t('fields.line_total')}
                                        </span>
                                        <Money
                                            amount={fromCents(lineTotal)}
                                            className="font-semibold"
                                        />
                                    </p>
                                </div>
                            </div>
                        );
                    })}
                    <div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => lines.append(emptyLine())}
                        >
                            <Plus aria-hidden="true" />
                            {t('supplier_orders.add_line')}
                        </Button>
                    </div>
                    {linesError && <FieldError>{linesError}</FieldError>}
                    <p className="flex items-baseline justify-between gap-3 rounded-lg bg-muted px-3 py-2.5 text-sm">
                        <span className="font-medium">{t('fields.total')}</span>
                        <Money
                            amount={fromCents(totalCents)}
                            className="text-base font-semibold"
                        />
                    </p>
                </fieldset>

                <TextareaField
                    control={form.control}
                    name="notes"
                    label={t('fields.details')}
                    description={t('supplier_orders.notes_hint')}
                    dir="auto"
                    rows={3}
                />
            </form>
        </ResourceSheetForm>
    );
}
